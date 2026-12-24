<?php

declare(strict_types=1);

namespace Maduser\Aldente\Studio\Http;

use Illuminate\Http\Request;

final class LocalAccess
{
    public static function allows(Request $request): bool
    {
        return in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true)
            && ! $request->headers->has('X-Forwarded-For') && ! $request->headers->has('Forwarded');
    }
}
