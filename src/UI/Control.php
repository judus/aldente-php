<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

use Maduser\Aldente\Graph\Exceptions\InvalidControl;
use Maduser\Aldente\Graph\Exceptions\InvalidNodeSchema;
use Maduser\Aldente\Graph\Validation\Signal;

abstract readonly class Control implements Element
{
    public string $label;

    protected function __construct(public string $name, public string $type, public string|bool|int|float $default, ?string $label, public bool $connectable)
    {
        $this->label = $label ?? ucfirst($name);
        Signal::checkName($name, $this->label);
        if (! $this->valid($default)) {
            throw new InvalidNodeSchema("Invalid default for $name");
        }
    }

    final public function fields(): iterable
    {
        yield $this;
    }

    final public function layout(): array
    {
        return ['kind' => 'field', 'key' => $this->name];
    }

    final public function read(mixed $value, string $nodeId): string|bool|int|float
    {
        // JSON numbers have no integer vs float distinction.
        if ($this->type === 'float' && is_int($value)) {
            $value = (float) $value;
        }
        if (! is_scalar($value) || ! $this->valid($value)) {
            throw new InvalidControl($nodeId, $this->name);
        }

        return $value;
    }

    private function valid(mixed $value): bool
    {
        return Signal::accepts($this->type, $value) && $this->allows($value);
    }

    protected function allows(mixed $value): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    abstract protected function widget(): array;

    /** @return array<string,mixed> */
    final public function spec(): array
    {
        return ['key' => $this->name, 'label' => $this->label, 'initial' => $this->default, 'connectable' => $this->connectable] + $this->widget();
    }
}
