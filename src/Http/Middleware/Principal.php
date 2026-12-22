<?php

declare(strict_types=1);

namespace Werft\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class Principal
{
    /** @param Closure(Request):Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof Authenticatable) {
            abort(401);
        }
        $id = $user->getAuthIdentifier();
        if (! is_string($id) && ! is_int($id)) {
            abort(401);
        }
        $request->attributes->set('werft.actor', (string) $id);
        $request->attributes->set('werft.owner', hash('sha256', $user::class."\0".$id));
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
