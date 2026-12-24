<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Exceptions;

final class InvalidContextAccess extends \LogicException implements GraphException
{
    public function __construct(public readonly string $nodeId, public readonly string $field, string $reason)
    {
        parent::__construct("$reason at $nodeId / $field");
    }
}
