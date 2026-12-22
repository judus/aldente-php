<?php

declare(strict_types=1);

namespace Werft\Graph\Compilation;

use Werft\Graph\Catalog\Operation;
use Werft\Graph\UI;

final class Step
{
    /** @var array<string,Slot> */
    public array $sources = [];

    /** @var array<string,bool|int|float|string> */
    public array $values;

    public bool $routesError = false;

    public function __construct(public readonly Operation $operation)
    {
        $this->values = array_map(fn (UI\Control $control) => $control->default, $operation->schema->controls);
    }
}
