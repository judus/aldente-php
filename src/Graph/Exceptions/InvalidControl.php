<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Exceptions;

final class InvalidControl extends InvalidGraph
{
    public function __construct(public readonly string $nodeId, public readonly string $field, string $reason = 'Invalid')
    {
        parent::__construct("$reason control $nodeId / $field");
    }
}
