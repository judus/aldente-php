<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Laravel\Ai\AnonymousAgent;
use Laravel\Ai\Contracts\HasMiddleware;

class WorkflowAgent extends AnonymousAgent implements HasMiddleware
{
    private Budget $budget;

    private int $limit;

    private int $steps;

    public function configure(Budget $budget, int $limit, int $steps): void
    {
        $this->budget = $budget;
        $this->limit = $limit;
        $this->steps = $steps;
    }

    /** @return list<Budget> */
    public function middleware(): array
    {
        return [$this->budget];
    }

    public function maxTokens(): int
    {
        return $this->limit;
    }

    public function maxSteps(): int
    {
        return $this->steps;
    }
}
