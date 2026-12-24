<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Exceptions;

final class MissingInput extends InvalidGraph
{
    public function __construct(public readonly string $nodeId, public readonly string $field)
    {
        parent::__construct("Connect $nodeId / $field before running.");
    }
}
