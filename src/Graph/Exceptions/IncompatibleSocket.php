<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Exceptions;

final class IncompatibleSocket extends InvalidGraph
{
    public function __construct(public readonly string $from, public readonly string $to, public readonly string $actual, public readonly string $expected)
    {
        parent::__construct("Cannot connect $from ($actual) to $to ($expected).");
    }
}
