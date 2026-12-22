<?php

declare(strict_types=1);

namespace Werft\Graph;

final readonly class Slot
{
    public function __construct(public string $id, public string $key, public string $type) {}
}
