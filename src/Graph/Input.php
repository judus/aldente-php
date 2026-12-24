<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

readonly class Input extends Port
{
    public function spec(): array
    {
        return parent::spec() + ($this->type === TypeVariable::Sequence->value ? ['alternatives' => [JsonDocument::class]] : []);
    }
}
