<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp;

enum RetryPolicy: string
{
    case CorrectInput = 'correct_input';
    case Refresh = 'refresh_state';
    case Permission = 'request_permission';
    case CheckOutcome = 'check_outcome';
    case Stop = 'stop';

    public function advice(): string
    {
        return match ($this) {
            self::CorrectInput => 'Correct the input and retry.',
            self::Refresh => 'Read current state, reconcile changes and retry only if still applicable.',
            self::Permission => 'Ask the host administrator for access before retrying.',
            self::CheckOutcome => 'Check what completed before retrying. Do not repeat a write or run blindly.',
            self::Stop => 'Stop and report the problem to the host administrator.',
        };
    }
}
