<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

final readonly class LineInput extends TextField
{
    protected function kind(): string
    {
        return 'line';
    }

    protected function allows(mixed $value): bool
    {
        return is_string($value) && strpbrk($value, "\r\n") === false && parent::allows($value);
    }
}
