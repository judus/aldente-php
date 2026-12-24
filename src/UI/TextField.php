<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

use Maduser\Aldente\Graph\Exceptions\InvalidNodeSchema;
use Maduser\Aldente\Graph\Validation\TextLength;

abstract readonly class TextField extends Control
{
    public const MAX_LENGTH = 65536;

    final public function __construct(string $name, string $default, ?string $label = null, bool $connectable = false, public int $maxLength = 120)
    {
        if ($maxLength < 1 || $maxLength > self::MAX_LENGTH) {
            throw new InvalidNodeSchema("Invalid text length for $name");
        }
        parent::__construct($name, 'string', $default, $label, $connectable);
    }

    protected function allows(mixed $value): bool
    {
        return is_string($value) && TextLength::utf16($value) <= $this->maxLength;
    }

    abstract protected function kind(): string;

    final protected function widget(): array
    {
        return ['kind' => $this->kind(), 'maxLength' => $this->maxLength];
    }
}
