<?php

declare(strict_types=1);

namespace Werft\Graph;

use Closure;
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
    public function present(mixed $value): string|int|float|bool
    {
        if ($this->preview === null) {
            return is_object($value) ? $this->type : $value;
        }

        $text = ($this->preview)($value);
        if (! Signal::accepts('string', $text)) {
            throw new \LogicException("Expected a UTF-8 string preview for $this->name");
        }

        return $text;
    }
}
