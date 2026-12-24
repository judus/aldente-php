<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

final readonly class TextInput extends TextField
{
    protected function kind(): string
    {
        return 'text';
    }
}
