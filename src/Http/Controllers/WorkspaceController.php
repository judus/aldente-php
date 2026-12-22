<?php

declare(strict_types=1);

namespace Werft\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Werft\Graph\Exceptions\InvalidGraph;
use Werft\Laravel\Exceptions\InvalidWorkspace;
use Werft\Laravel\Exceptions\WorkspaceConflict;
use Werft\Laravel\Workspace\WorkspaceStore;

final readonly class WorkspaceController
{
    public function __construct(private WorkspaceStore $store) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->store->read($request->attributes->getString('werft.owner')));
    }

    public function save(Request $request): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        $json = $request->getContent();
        abort_if(strlen($json) > 4194304, 413);
        try {
            return response()->json(['revision' => $this->store->save($request->attributes->getString('werft.owner'), $request->headers->get('X-Werft-Revision'), $json)]);
        } catch (WorkspaceConflict) {
            abort(409);
        } catch (\JsonException|InvalidGraph|InvalidWorkspace $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }
}
