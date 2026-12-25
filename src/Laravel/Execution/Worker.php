<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Execution;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Graph\Exceptions\OutputLimitExceeded;
use Maduser\Aldente\Graph\Execution\Frame;
use Maduser\Aldente\Graph\Execution\Runner;
use Maduser\Aldente\Graph\Nodes\Text\OutputText;
use Maduser\Aldente\Graph\Nodes\Text\PreviewText;
use Maduser\Aldente\Graph\PdfDocument;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;
use Maduser\Aldente\Laravel\Exceptions\RunCancelled;
use Maduser\Aldente\Laravel\Exceptions\StudioConfigurationException;
use Maduser\Aldente\Laravel\Nodes\PreviewPdf;
use Maduser\Aldente\Laravel\Results\ResultWriter;
use stdClass;
use Throwable;

/** A fresh PHP process owns one invocation and all live values, including during inspection. */
final class Worker
{
    private ?InspectionTrace $capture = null;

    private bool $step = false;

    private int $previewBytes = 0;

    /** @var array<string,true> Count each graph step once across repeated visits. */
    private array $visited = [];

    private bool $recovered = false;

    /** @var array<string,string> */
    private array $trace = [];

    /** @var array<string,array{before:string,after:string}> */
    private array $boundaries = [];

    /** @var list<array{id:string,title:string,value:scalar,preview:bool}> */
    private array $displays = [];

    public static function pending(?string $uuid = null): ?Run
    {
        $query = Run::query()->where('status', 'queued');
        if ($uuid !== null) {
            $query->where('uuid', $uuid);
        }
        $query->orderByDesc('priority')->orderBy('id');

        return $query->first();
    }

    public function once(?string $uuid = null): void
    {
        $run = self::pending($uuid);
        if (! $run || ! $run->transition(['status' => 'running', 'deadline' => now()->addSeconds(Config::integer('aldente.run_seconds'))])) {
            return;
        }
        $id = $run->id;
        $this->boundaries = $run->boundaries;
        try {
            if ($run->snapshot === null) {
                throw new StudioConfigurationException('Missing run snapshot');
            }
            $job = json_decode($run->snapshot, false, 64, JSON_THROW_ON_ERROR);
            if (! $job instanceof stdClass || ! ($job->document ?? null) instanceof stdClass || ! ($job->inputs ?? null) instanceof stdClass || ! is_bool($job->capture ?? null)) {
                throw new StudioConfigurationException('Corrupt run snapshot');
            }
            $this->capture = $job->capture ? new InspectionTrace($run->uuid) : null;
            $user = Auth::user();
            if (! $user) {
                Auth::onceUsingId($run->actor);
                $user = Auth::user();
            }
            $actor = $user?->getAuthIdentifier();
            if ((! is_string($actor) && ! is_int($actor)) || ! hash_equals($run->owner, hash('sha256', $user::class."\0".$run->actor)) || (string) $actor !== $run->actor) {
                throw new StudioConfigurationException('The run owner is unavailable');
            }
            $document = clone $job->document;
            if (get_object_vars($job->inputs) !== []) {
                $document->runInputs = $job->inputs;
            }
            app()->instance(ResultWriter::class, new ResultWriter($run, json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)));
            $outputs = app(Runner::class)->run($job->document, get_object_vars($job->inputs), fn (Frame $frame) => $this->boundary($id, $frame), static function () use ($id): void {
                if (! Run::query()->whereKey($id)->whereIn('status', ['running', 'pausing'])->exists()) {
                    throw new RunCancelled('Run stopped');
                }
            });
            $this->finish($id, Run::finish($this->recovered ? 'completed_with_errors' : 'completed') + ['results' => json_encode([...$outputs, ...$this->displays], JSON_THROW_ON_ERROR), 'done' => $run->total]);
        } catch (RunCancelled $error) {
            $this->finish($id, Run::finish('cancelled', $error->getMessage()));
        } catch (AiRequestFailed|InvalidEdition|InvalidGraph|OutputLimitExceeded $error) {
            $this->finish($id, Run::finish('failed', $error->getMessage()));
        } catch (Throwable $error) {
            $this->finish($id, Run::finish('failed', 'Execution failed. Check the worker log.'));
            report($error);
        } finally {
            app()->forgetInstance(ResultWriter::class);
        }
    }

    /** @param array<string,mixed> $changes */
    private function finish(int $id, array $changes): void
    {
        $this->publishTrace();
        do {
            $run = Run::query()->findOrFail($id, ['id', 'status', 'revision', 'breakpoints', 'exceptions']);
            if (! in_array($run->status, Run::ACTIVE, true)) {
                return;
            }
            if ($run->status === 'cancelling') {
                $changes = Run::finish('cancelled');
            }
        } while (! $run->transition($changes));
    }

    private function publishTrace(): void
    {
        try {
            $this->capture?->publish();
        } catch (Throwable $error) {
            // An instrumentation failure must never invite replay of side effects.
            report($error);
        }
    }

    private function matches(Run $run, string $node, string $phase): bool
    {

        foreach ($run->breakpoints as $key => $armed) {
            if ($phase === $armed && $this->boundaries[$key][$phase] === $node) {
                return true;
            }
        }

        return false;
    }

    private function boundary(int $id, Frame $frame): void
    {
        $phase = match (true) {
            $frame->skipped => 'skipped',
            $frame->error !== null => 'exception',
            $frame->outputs === null => 'before',
            default => 'after',
        };
        if ($phase !== 'before') {
            $this->capture?->record($frame);
        }
        $clear = $phase === 'before' && isset($this->trace[$frame->id]);
        if ($clear) {
            unset($this->trace[$frame->id]);
        }
        if ($frame->error) {
            $this->recovered = true;
            $this->trace[$frame->id] = $frame->unhandled() ? 'unhandled' : 'routed';
        } elseif ($frame->skipped) {
            $this->trace[$frame->id] = 'skipped';
        }
        $review = false;
        $class = $frame->step->operation->class;
        if ($frame->outputs !== null) {
            $this->visited[$frame->id] = true;
            if ($phase === 'after' && $class === PreviewPdf::class) {
                $pdf = $frame->outputs['pdf'];
                if (! $pdf instanceof PdfDocument) {
                    throw new StudioConfigurationException('Expected a PDF');
                }
                $this->previewBytes += strlen($pdf->bytes);
                if ($this->previewBytes > 16 * 1024 * 1024) {
                    throw new OutputLimitExceeded($frame->id, 'pdf');
                }
                PdfPreview::capture($id, $frame->id, $pdf);
                $review = $frame->inputs['pause'] === true;
            }
            if ($phase === 'after' && ($class === OutputText::class || $class === PreviewText::class)) {
                $value = $frame->outputs['result'];
                if (! is_string($value)) {
                    throw new StudioConfigurationException('Expected text');
                }
                $this->displays[] = ['id' => $frame->id.'/result', 'title' => $frame->step->operation->schema->name, 'value' => $value, 'preview' => $class === PreviewText::class];
            }
        }
        do {
            $run = Run::query()->findOrFail($id, ['id', 'status', 'revision', 'breakpoints', 'exceptions']);
            if (! in_array($run->status, ['running', 'pausing'], true)) {
                throw new RunCancelled('Run stopped');
            }
            $onException = $frame->error !== null && (($run->exceptions === 'all' && ! $frame->unconsumed) || ($run->exceptions === 'unhandled' && $frame->unhandled()));
            $stop = ! $frame->skipped && ($review || $onException || $run->status === 'pausing' || ($this->step && $phase !== 'before') || $this->matches($run, $frame->id, $phase));
            $changes = ['node' => $frame->id, 'phase' => $phase, 'done' => count($this->visited)];
            if ($clear || $frame->skipped || $frame->error) {
                $changes['trace'] = $this->trace;
            }
            if ($stop) {
                // A client that observes this revision must already be able to fetch the trace.
                $this->publishTrace();
                $inspection = $frame->inspect();
                if ($review) {
                    foreach ($this->displays as $display) {
                        if ($display['preview']) {
                            $inspection['values']['previews'][$display['id']] = $display['value'];
                            $inspection['types']['previews'][$display['id']] = get_debug_type($display['value']);
                        }
                    }
                }
                $inspection['types'] = (object) $inspection['types'];
                $changes += ['status' => 'paused', 'inspection' => json_encode($inspection, JSON_THROW_ON_ERROR)];
            } else {
                $changes['inspection'] = $frame->iteration ? json_encode(['values' => ['iteration' => (object) $frame->iteration->progress()], 'types' => null], JSON_THROW_ON_ERROR) : null;
            }
        } while (! $run->transition($changes));
        if (! $stop) {
            if ($phase === 'before') {
                $this->capture?->start();
            }

            return;
        }
        $until = microtime(true) + Config::integer('aldente.pause_seconds');
        while (microtime(true) < $until) {
            usleep(150000);
            $run = Run::query()->findOrFail($id, ['id', 'status', 'revision', 'breakpoints', 'exceptions']);
            if ($run->status === 'paused') {
                continue;
            }
            if (! in_array($run->status, ['resuming', 'stepping'], true)) {
                throw new RunCancelled('Run stopped');
            }
            $this->step = $run->status === 'stepping';
            if ($run->transition(['status' => 'running', 'inspection' => null])) {
                if ($phase === 'before') {
                    $this->capture?->start();
                }

                return;
            }
        }
        throw new RunCancelled('Inspection timed out');
    }
}
