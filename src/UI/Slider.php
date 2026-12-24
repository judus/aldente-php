<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

final readonly class Slider extends Range
{
    protected function kind(): string
    {
        return 'slider';
    }
}
