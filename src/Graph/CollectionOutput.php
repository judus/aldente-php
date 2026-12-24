<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

final readonly class CollectionOutput extends Output
{
    public function __construct(string $name, string|TypeVariable $itemType, ?string $label = null)
    {
        parent::__construct($name, TypeVariable::collectionOf($itemType), $label,
            static fn (ValueList $list): string => count($list->items).' items');
    }
}
