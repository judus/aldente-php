<?php

declare(strict_types=1);

namespace Werft\Graph\UI;

final readonly class Row extends Container
{
    public function layout(): array
    {
        return ['kind' => 'row', 'children' => $this->children()];
    }
}
