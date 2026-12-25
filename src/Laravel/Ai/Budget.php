<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Closure;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\PendingStep;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;

/** One ledger for all branches of a conversation, including tool follow-ups. */
final class Budget
{
    private int $tokens = 0;

    private int $spent = 0;

    /** @param Closure():void $checkpoint */
    public function __construct(public readonly Model $model, private readonly int $tokenLimit, private readonly int $costLimit, private readonly Closure $checkpoint)
    {
        if ($costLimit > 0 && $model->inputRate === null) {
            throw new AiRequestFailed('Set service rates before enabling a cost limit.');
        }
    }

    public function tokens(): int
    {
        return $this->tokens;
    }

    public function cost(): ?int
    {
        return $this->model->inputRate === null ? null : $this->spent;
    }

    /** @param Closure(PendingStep): StepResult $next */
    public function handle(PendingStep $step, Closure $next): StepResult
    {
        ($this->checkpoint)();
        if ($this->tokens >= $this->tokenLimit || ($this->costLimit > 0 && $this->spent >= $this->costLimit)) {
            throw new AiRequestFailed('Conversation budget exhausted.');
        }

        return $next($step)->then(function (StepResponse $response): void {
            $u = $response->usage;
            if ($u->inputTokens <= 0 || $u->outputTokens < 0) {
                throw new AiRequestFailed('Provider did not report valid usage.');
            }
            $this->tokens += $u->totalTokens();
            $this->spent += intdiv($u->inputTokens * ($this->model->inputRate ?? 0) + $u->outputTokens * ($this->model->outputRate ?? 0) + 999, 1000);
            if ($this->tokens > $this->tokenLimit || ($this->costLimit > 0 && $this->spent > $this->costLimit)) {
                throw new AiRequestFailed('Conversation exceeded its token or cost limit. No further steps will run.');
            }
            if ($response->raw?->json('status') !== 'completed') {
                throw new AiRequestFailed('The model did not finish. Check the token limit.');
            }
        });
    }
}
