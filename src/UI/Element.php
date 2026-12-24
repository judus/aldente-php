<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

interface Element
{
    /** @return iterable<Control> */
    public function fields(): iterable;

    /** @return array<string,mixed> */
    public function layout(): array;
}
