<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Exceptions;

final class OutputLimitExceeded extends \RuntimeException implements GraphException
{
    public function __construct(public readonly string $nodeId, public readonly string $output)
    {
        parent::__construct("Output budget exceeded at $nodeId / $output");
    }
}
