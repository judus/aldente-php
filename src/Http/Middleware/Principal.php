<?php

declare(strict_types=1);

namespace Werft\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class Principal
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user && $user->getAuthIdentifier() !== null, 401);
        $request->attributes->set('werft.owner', hash('sha256', $user::class."\0".$user->getAuthIdentifier()));
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
