<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

final readonly class CollectionInput extends Input
{
    public function __construct(string $name, string|TypeVariable $itemType, ?string $label = null)
    {
        parent::__construct($name, TypeVariable::collectionOf($itemType), $label);
    }
}
