<?php

declare(strict_types=1);

namespace Werft\Graph\UI;

use Werft\Graph\Exceptions\InvalidNodeSchema;
use Werft\Graph\Validation\Signal;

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
        if ($min >= $max || $step <= 0 || ($max - $min) / $step > 1000000000 || ! $this->allows($max)) {
            throw new InvalidNodeSchema("Invalid range for $name");
        }
        parent::__construct($name, $type, $default, $label, $connectable);
    }

    protected function allows(mixed $value): bool
    {
        if (! is_int($value) && ! is_float($value)) {
            return false;
        }
        $ticks = ($value - $this->min) / $this->step;

        return $value >= $this->min && $value <= $this->max && abs($ticks - round($ticks)) <= 1e-7;
    }

    abstract protected function kind(): string;

    protected function widget(): array
    {
        return ['kind' => $this->kind(), 'min' => $this->min, 'max' => $this->max, 'step' => $this->step, 'numeric' => $this->type];
    }
}
