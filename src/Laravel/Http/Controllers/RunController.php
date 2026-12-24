<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Laravel\Exceptions\RunConflict;
use Maduser\Aldente\Laravel\Execution\InspectionTrace;
use Maduser\Aldente\Laravel\Execution\PdfPreview;
use Maduser\Aldente\Laravel\Execution\Run;
use Maduser\Aldente\Laravel\Execution\RunControl;
use Maduser\Aldente\Laravel\Execution\RunQueue;
use Maduser\Aldente\Laravel\Results\StoredResult;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class RunController
{
    private function body(Request $request): stdClass
    {
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 524288, 413);
        try {
            $body = json_decode($request->getContent(), false, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            abort(422, 'Malformed JSON');
        }
        if (! $body instanceof stdClass) {
            abort(422, 'Expected an object');
        }

        return $body;
    }

    public function submit(Request $request, RunQueue $queue, WorkflowController $workflows, ?string $workflow = null): JsonResponse
    {
        $body = $this->body($request);
        $scope = null;
        if ($workflow !== null) {
            $file = $workflows->saved($request, $workflow);
            abort_if(count(array_diff(array_keys(get_object_vars($body)), ['inputs'])) > 0, 422, 'Only named inputs may be supplied');
            $document = $file->saved;
            $name = $file->name;
            $scope = $request->attributes->getString('aldente.scope');
        } else {
            $workflow = $body->workflow ?? null;
            $name = $body->name ?? null;
            $document = $body->document ?? null;
        }
        $inputs = property_exists($body, 'inputs') ? $body->inputs : new stdClass;
        $points = $body->breakpoints ?? new stdClass;
        $capture = property_exists($body, 'capture') ? $body->capture : false;
        $copies = $body->copies ?? 1;
        $next = $body->next ?? false;
        $exceptions = property_exists($body, 'exceptions') ? $body->exceptions : 'never';
        if (! is_bool($capture) || ! is_string($exceptions) || ! is_string($workflow) || ! is_string($name) || ! $inputs instanceof stdClass || ! $points instanceof stdClass || ! is_int($copies) || ! is_bool($next)) {
            abort(422, 'Invalid run submission');
        }
        try {
            $ids = $queue->submit($request->attributes->getString('aldente.owner'), $request->attributes->getString('aldente.actor'), $workflow, $name, $document, $inputs, $points, $copies, $next, $scope, $exceptions, $capture);

            return response()->json(['id' => $ids[0], 'ids' => $ids, 'status' => 'queued'], 202);
        } catch (InvalidGraph $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }

    private function find(Request $request, string $uuid): Run
    {
        $query = Run::query()->where('uuid', $uuid)->where('owner', $request->attributes->getString('aldente.owner'));
        if ($request->attributes->has('aldente.scope')) {
            $query->where('scope', $request->attributes->getString('aldente.scope'));
        }

        return $query->firstOrFail();
    }

    public function index(Request $request): JsonResponse
    {
        $query = Run::query()->where('owner', $request->attributes->getString('aldente.owner'));
        $query->select(['uuid', 'workflow', 'name', 'status', 'done', 'total', 'node', 'phase', 'error', 'revision', 'created_at']);
        $active = clone $query;
        $active->whereIn('status', Run::ACTIVE)->orderByDesc('priority')->orderBy('id');
        $query->whereNotIn('status', Run::ACTIVE)->orderByDesc('id')->limit(30);
        $rows = [];
        foreach ([$active, $query] as $list) {
            foreach ($list->get() as $run) {
                $rows[] = $run->summary();
            }
        }

        return response()->json($rows);
    }

    public function show(Request $request, string $uuid): JsonResponse
    {
        $run = $this->find($request, $uuid);
        $debug = ! $request->attributes->has('aldente.scope');
        $files = [];
        $previews = [];
        if ($debug) {
            foreach (PdfPreview::query()->where('run_id', $run->id)->get(['uuid', 'node']) as $preview) {
                $previews[] = ['id' => $preview->uuid, 'node' => $preview->node];
            }
            foreach (StoredResult::query()->where('owner', $run->owner)->where('run', $uuid)->get() as $file) {
                $files[] = $file->describe();
            }
        }

        return response()->json($run->detail($debug) + ['files' => $files, 'pdfPreviews' => $previews, 'capture' => $debug ? InspectionTrace::read($uuid) : null])->header('Cache-Control', 'private, no-store');
    }

    public function pdf(Request $request, string $uuid, string $preview): Response
    {
        $run = $this->find($request, $uuid);
        $pdf = PdfPreview::query()->where('run_id', $run->id)->findOrFail($preview);

        return response($pdf->contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="preview.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Stream status changes only. Reconnect after 15 seconds or a pause. */
    public function events(Request $request, string $uuid): StreamedResponse
    {
        $run = $this->find($request, $uuid);

        return response()->stream(static function () use ($run): void {
            $end = microtime(true) + 15;
            $last = -1;
            do {
                if ($last !== $run->revision) {
                    $last = $run->revision;
                    echo "id: $last\nevent: run\ndata: ".json_encode($run->summary(), JSON_THROW_ON_ERROR)."\n\n";
                    if (ob_get_level() > 0) {
                        ob_flush();
                    }
                    flush();
                }
                if (! in_array($run->status, Run::ACTIVE, true) || $run->status === 'paused' || connection_aborted()) {
                    break;
                }
                usleep(250000);
                $run->refresh();
            } while (microtime(true) < $end);
        }, 200, ['Content-Type' => 'text/event-stream', 'X-Accel-Buffering' => 'no']);
    }

    public function outputs(Request $request, string $uuid): JsonResponse
    {
        $outputs = $this->find($request, $uuid)->detail(false)['outputs'];

        return response()->json($outputs);
    }

    public function command(Request $request, string $uuid, string $action): JsonResponse
    {
        $run = $this->find($request, $uuid);

        $body = $action === 'breakpoints' ? $this->body($request) : new stdClass;
        try {
            (new RunControl)->apply($run, $action, is_string($body->node ?? null) ? $body->node : null, is_string($body->phase ?? null) ? $body->phase : null);
        } catch (RunConflict $e) {
            abort(409, $e->getMessage());
        } catch (InvalidGraph $e) {
            abort(422, $e->getMessage());
        }

        return response()->json($run->refresh()->summary());
    }
}
