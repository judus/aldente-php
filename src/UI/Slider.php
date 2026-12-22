<?php

declare(strict_types=1);

namespace Werft\Graph\UI;

final readonly class Slider extends Range
{
    protected function kind(): string
    {
        return 'slider';
    }
}
