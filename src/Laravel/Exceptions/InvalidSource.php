<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Exceptions;

final class InvalidSource extends \DomainException implements StudioException
{
    public function __construct(string $message, public readonly ?int $sourceLine = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
