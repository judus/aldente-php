<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

use Maduser\Aldente\Graph\Exceptions\InvalidNodeSchema;
use Maduser\Aldente\Graph\Validation\Signal;

abstract readonly class Range extends Control
{
    final public function __construct(string $name, public int|float $min, public int|float $max, public int|float $step, int|float $default, ?string $label = null, bool $connectable = false)
    {
        $type = get_debug_type($default);
        foreach ([$min, $max, $step] as $number) {
            if (! Signal::accepts($type, $number)) {
                throw new InvalidNodeSchema("Use consistent numeric types for $name");
            }
        }
        if ($min >= $max || $step <= 0 || ($step !== 1 && ($max - $min) / $step > 1_000_000_000) || ! $this->allows($max)) {
            throw new InvalidNodeSchema("Invalid range for $name");
        }
        parent::__construct($name, $type, $default, $label, $connectable);
    }

    protected function allows(mixed $value): bool
    {
        if (! is_int($value) && ! is_float($value)) {
            return false;
        }
        if ($value < $this->min || $value > $this->max) {
            return false;
        }
        // Every in-range integer fits a unit step, even across the full safe range.
        if ($this->step === 1) {
            return true;
        }
        $ticks = ($value - $this->min) / $this->step;

        return abs($ticks - round($ticks)) <= 1e-7;
    }

    abstract protected function kind(): string;

    protected function widget(): array
    {
        return ['kind' => $this->kind(), 'min' => $this->min, 'max' => $this->max, 'step' => $this->step, 'numeric' => $this->type];
    }
}
