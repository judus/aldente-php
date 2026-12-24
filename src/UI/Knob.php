<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

final readonly class Knob extends Range
{
    protected function kind(): string
    {
        return 'knob';
    }
}
