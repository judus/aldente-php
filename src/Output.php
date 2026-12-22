<?php

declare(strict_types=1);

namespace Werft\Graph;

final readonly class Output extends Port
{
    public function spec(): array
    {
        return parent::spec() + ['assignableTo' => Signal::targets($this->type)];
    }
}
