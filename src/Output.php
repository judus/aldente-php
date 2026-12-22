<?php

declare(strict_types=1);

namespace Werft\Graph;

use Closure;
use Werft\Graph\Exceptions\InvalidNodeOutput;
use Werft\Graph\Validation\Signal;

final readonly class Output extends Port
{
    public function __construct(string $name, string $type, ?string $label = null, private ?Closure $preview = null)
    {
        parent::__construct($name, $type, $label);
    }

    public function spec(): array
    {
        return parent::spec() + ['assignableTo' => Signal::targets($this->type)];
    }

    /** A preview is only computed for a terminal output, never for a cable. */
    public function present(string|int|float|bool|object $value, string $nodeId): string|int|float|bool
    {
        if ($this->preview === null) {
            return is_object($value) ? $this->type : $value;
        }

        $text = ($this->preview)($value);
        if (! is_string($text) || ! mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidNodeOutput($nodeId, $this->name, 'Expected a UTF-8 string preview');
        }

        return $text;
    }
}
