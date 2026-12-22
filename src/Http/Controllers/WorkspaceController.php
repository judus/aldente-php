<?php

declare(strict_types=1);

namespace Werft\Laravel\Http\Controllers;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Werft\Graph\Exceptions\InvalidGraph;
use Werft\Laravel\Exceptions\InvalidWorkspace;
use Werft\Laravel\Workspace\WorkspaceValidator;

final class WorkspaceController
{
    public function show(Request $request, WorkspaceValidator $validator): JsonResponse
    {
        $row = DB::table('werft_workspaces')->where('owner', $request->attributes->get('werft.owner'))->first();

        return response()->json(['revision' => $row?->revision, 'workspace' => $row ? $validator->stored($row->payload) : null]);
    }

    public function save(Request $request, WorkspaceValidator $validator): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        $json = $request->getContent();
        abort_if(strlen($json) > 4194304, 413);
        $owner = $request->attributes->get('werft.owner');
        $existing = DB::table('werft_workspaces')->where('owner', $owner)->first();
        $base = $request->header('X-Werft-Revision');
        abort_if($base !== $existing?->revision, 409);
        $previous = $existing ? $validator->stored($existing->payload) : null;
        try {
            $payload = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
            $validator->check($payload, $previous);
        } catch (\JsonException|InvalidGraph|InvalidWorkspace $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
        $revision = (string) Str::uuid();
        $data = ['revision' => $revision, 'payload' => $json, 'updated_at' => now()];
        // Compare again at write time. Concurrent first writers contend on the primary key.
        if ($existing) {
            $written = DB::table('werft_workspaces')->where('owner', $owner)->where('revision', $base)->update($data);
            abort_unless($written === 1, 409);
        } else {
            try {
                DB::table('werft_workspaces')->insert(['owner' => $owner] + $data);
            } catch (UniqueConstraintViolationException) {
                abort(409);
            }
        }

        return response()->json(['revision' => $revision]);
    }
}
