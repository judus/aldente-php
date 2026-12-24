<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Laravel\Exceptions\InvalidWorkspace;
use Maduser\Aldente\Laravel\Exceptions\WorkspaceConflict;
use Maduser\Aldente\Laravel\Workspace\WorkspaceStore;

final readonly class WorkspaceController
{
    public function __construct(private WorkspaceStore $store) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->store->read($request->attributes->getString('aldente.owner')));
    }

    public function save(Request $request): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        $json = $request->getContent();
        abort_if(strlen($json) > 4194304, 413);
        try {
            return response()->json(['revision' => $this->store->save($request->attributes->getString('aldente.owner'), $request->headers->get('X-Aldente-Revision'), $json)]);
        } catch (WorkspaceConflict) {
            abort(409);
        } catch (\JsonException|InvalidGraph|InvalidWorkspace $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }
}
