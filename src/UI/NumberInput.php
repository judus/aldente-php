<?php

declare(strict_types=1);

namespace Werft\Graph\UI;

final readonly class NumberInput extends Range
{
    protected function kind(): string
    {
        return 'number';
    }
}
