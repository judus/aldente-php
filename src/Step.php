<?php

declare(strict_types=1);

namespace Werft\Graph;

final class Step
{
    /** @var array<string,string> */
    public array $sources = [];

    /** @var array<string,bool|int|string> */
    public array $values;

    public function __construct(public readonly Operation $operation)
    {
        $this->values = $operation->defaults;
    }
}
