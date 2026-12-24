<?php

declare(strict_types=1);

namespace Werft\Graph\Execution;

use Closure;
use Werft\Graph\Compilation\Program;
use Werft\Graph\NodeError;

/** Mutable state belongs to a single invocation, including all nested iterations. */
final class RunState
{
    public int $remaining = 4194304;

    public int $iterations = 10000;

    public int $entries = 100000;

    /** @var array<string,array<string,string|int|float|bool|object>> */
    public array $cache = [];

    /** @var array<string,array{remaining:int,error:NodeError}> */
    public array $unhandled = [];

    /** @param Closure(Frame):void|null $observe */
    public function __construct(public readonly Program $program, public readonly ?Closure $observe) {}
}
