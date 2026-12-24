<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Compilation;

final readonly class Slot
{
    public function __construct(public string $id, public string $key, public string $type) {}
}
