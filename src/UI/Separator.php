<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

final readonly class Separator implements Element
{
    public function fields(): iterable
    {
        return [];
    }

    public function layout(): array
    {
        return ['kind' => 'separator'];
    }
}
