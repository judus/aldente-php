<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Execution;

use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Laravel\Exceptions\RunConflict;

final class RunControl
{
    public function apply(Run $run, string $action, ?string $node = null, ?string $phase = null): void
    {
        $status = $run->status;
        $change = match ($action) {
            'cancel' => match ($status) {
                'queued' => Run::finish('cancelled'),
                'running','pausing','paused','resuming','stepping' => ['status' => 'cancelling', 'inspection' => null],
                default => null
            },
            'resume','step' => $status === 'paused' ? ['status' => $action === 'resume' ? 'resuming' : 'stepping', 'inspection' => null] : null,
            'pause' => $status === 'running' ? ['status' => 'pausing'] : null,
            'breakpoints' => in_array($status, ['queued', 'running', 'paused', 'pausing'], true) ? $this->point($run, $node, $phase) : null,
            default => null,
        };
        if (! $change || ! $run->transition($change)) {
            throw new RunConflict('Run state changed or command unavailable. Refresh and try again.');
        }

    }

    /** @return array{breakpoints:array<string,string>} */
    private function point(Run $run, ?string $node, ?string $phase): array
    {
        $points = $run->breakpoints;
        if ($node === null || $phase === null) {
            throw new InvalidGraph('Expected node and phase');
        }
        RunQueue::checkBreakpoint($node, $phase === 'off' ? 'after' : $phase);
        if (! isset($run->boundaries[$node])) {
            throw new InvalidGraph('Node is not part of this run');
        }
        if ($phase === 'off') {
            unset($points[$node]);
        } else {
            $points[$node] = $phase;
        }

        return ['breakpoints' => $points];
    }
}
