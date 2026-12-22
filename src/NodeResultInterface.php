<?php

declare(strict_types=1);

namespace Werft\Graph;

interface NodeResultInterface
{
    /** @return array<string,mixed> */
    public function values(): array;

    /** @return array<string,string> */
    public function previews(): array;
}
