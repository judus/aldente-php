<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

final readonly class Route
{
    public function __construct(public string $id, public string $label, public string $value = '') {}
}
