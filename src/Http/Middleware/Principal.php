<?php

declare(strict_types=1);

namespace Werft\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Werft\Laravel\Workspace\Identity;

final class Principal
{
    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof Authenticatable) {
            abort(401);
        }
        $identity = new Identity($user);
        $request->attributes->set('werft.actor', $identity->actor);
        $request->attributes->set('werft.owner', $identity->owner);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
