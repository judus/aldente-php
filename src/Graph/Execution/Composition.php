<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Execution;

use Closure;
use Maduser\Aldente\Graph\Compilation\Plan;

final readonly class Composition
{
    /** @param Closure(array<array-key,mixed>):array<string,scalar|object> $invoke */
    public function __construct(public Plan $plan, private Closure $invoke) {}

    /** @param array<array-key,mixed> $inputs
     * @return array<string,scalar|object> */
    public function call(array $inputs): array
    {
        return ($this->invoke)($inputs);
    }
}
