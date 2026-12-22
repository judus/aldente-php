<?php

declare(strict_types=1);

namespace Werft\Graph;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Node
{
    public function __construct(public string $id, public string $title, public string $category) {}
}
