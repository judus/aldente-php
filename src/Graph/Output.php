<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

use Closure;
use Maduser\Aldente\Graph\Exceptions\InvalidNodeOutput;
use Maduser\Aldente\Graph\Validation\Signal;

readonly class Output extends Port
{
    public function __construct(string $name, string|TypeVariable $type, ?string $label = null, private ?Closure $preview = null)
    {
        parent::__construct($name, $type, $label);
    }

    public function spec(): array
    {
        $targets = Signal::targets($this->type);
        $spec = parent::spec() + ['assignableTo' => $targets];
        if (count($targets) > 1) {
            // A generic receiver can choose a parent type. Studio then needs
            // that type's own targets to validate the next cable.
            $spec['ancestors'] = array_map(Signal::targets(...), array_slice($targets, 1));
        }

        return $spec;
    }

    /** A preview is only computed for a terminal output, never for a cable. */
    public function present(string|int|float|bool|object $value, string $nodeId): string|int|float|bool
    {
        if ($this->preview === null) {
            return is_object($value) ? ($this->type === TypeVariable::T->value ? get_debug_type($value) : $this->type) : $value;
        }

        $text = ($this->preview)($value);
        if (! is_string($text) || ! mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidNodeOutput($nodeId, $this->name, 'Expected a UTF-8 string preview');
        }

        return $text;
    }
}
