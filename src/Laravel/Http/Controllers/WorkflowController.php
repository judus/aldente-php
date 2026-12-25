<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Laravel\Workspace\WorkspaceValidator;

final readonly class WorkflowController
{
    public function __construct(private WorkspaceValidator $validator) {}

    /** @return list<object{id:string,name:string,saved:\stdClass}> */
    private function files(Request $request): array
    {
        $scope = $request->attributes->get('aldente.workflow');
        $row = DB::table('aldente_workspaces')->where('owner', $request->attributes->getString('aldente.owner'))->first();
        $files = [];
        if ($row) {
            foreach ($this->validator->stored($row->payload)->files as $file) {
                if ($file->saved !== null && ($scope === null || $scope === $file->id)) {
                    $files[] = (object) ['id' => $file->id, 'name' => $file->name, 'saved' => $file->saved];
                }
            }
        }
        abort_if($scope !== null && ! $files, 404);

        return $files;
    }

    /** @return object{id:string,name:string,saved:\stdClass} */
    public function saved(Request $request, string $workflow): object
    {
        foreach ($this->files($request) as $file) {
            if ($file->id === $workflow) {
                return $file;
            }
        }
        abort(404);
    }

    public function index(Request $request): JsonResponse
    {
        $items = [];
        foreach ($this->files($request) as $file) {
            $items[] = ['id' => $file->id, 'name' => $file->name];
        }

        return response()->json($items);
    }

    public function schema(Request $request, string $workflow, Compiler $compiler): JsonResponse
    {
        $file = $this->saved($request, $workflow);

        try {
            return response()->json(['id' => $file->id, 'name' => $file->name] + $compiler->compile($file->saved)->schema());
        } catch (InvalidGraph $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }

    public function key(Request $request, string $workflow): JsonResponse
    {
        $owner = $request->attributes->getString('aldente.owner');
        $where = compact('owner', 'workflow');
        if ($request->isMethod('DELETE')) {
            DB::table('aldente_keys')->where($where)->delete();

            return response()->json(['revoked' => true]);
        }
        Gate::authorize('aldente.issueKey');
        $this->saved($request, $workflow);
        $token = bin2hex(random_bytes(32));
        DB::table('aldente_keys')->updateOrInsert($where, ['actor' => $request->attributes->getString('aldente.actor'), 'digest' => hash('sha256', $token)]);

        return response()->json(compact('token'), 201);
    }
}
