<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class WorkflowKey
{
    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (! $token) {
            abort(401);
        }
        $digest = hash('sha256', $token);
        $record = DB::table('aldente_keys')->where('digest', $digest)->first();
        if (! $record) {
            abort(401);
        }
        $request->attributes->set('aldente.scope', $digest);
        $request->attributes->set('aldente.actor', $record->actor);
        $request->attributes->set('aldente.owner', $record->owner);
        $request->attributes->set('aldente.workflow', $record->workflow);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
