<?php

declare(strict_types=1);

namespace Werft\Graph\UI;

final readonly class TextInput extends TextField
{
    protected function kind(): string
    {
        return 'text';
    }
}
