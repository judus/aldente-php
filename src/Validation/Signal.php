<?php

declare(strict_types=1);

namespace Werft\Graph\Validation;

use Werft\Graph\Exceptions\InvalidNodeSchema;
use Werft\Graph\TypeVariable;

final class Signal
{
    public const SCALARS = ['int', 'float', 'bool', 'string'];

    public static function checkName(string $name, string $label): void
    {
        if (! preg_match('/^[a-z][a-zA-Z0-9_]{0,63}$/D', $name) || in_array($name, ['constructor', 'toString', 'valueOf', 'toLocaleString', 'isPrototypeOf', 'hasOwnProperty', 'propertyIsEnumerable'], true) || trim($label) === '') {
            throw new InvalidNodeSchema("Invalid field name or label for $name");
        }
    }

    public static function checkType(string $type): void
    {
        if (! in_array($type, self::SCALARS, true) && ! class_exists($type) && ! interface_exists($type)) {
            throw new InvalidNodeSchema("Unknown socket type $type");
        }
    }

    /** @return list<string> */
    public static function targets(string $type): array
    {
        if ($type === TypeVariable::T->value || in_array($type, self::SCALARS, true)) {
            return [$type];
        }

        $parents = class_parents($type);
        $interfaces = class_implements($type);
        if ($parents === false || $interfaces === false) {
            throw new InvalidNodeSchema("Cannot resolve socket type $type");
        }

        return [$type, ...array_values($parents), ...array_values($interfaces)];
    }

    public static function accepts(string $type, mixed $value): bool
    {
        return match ($type) {
            'int' => is_int($value) && abs($value) <= 9007199254740991,
            'float' => is_float($value) && is_finite($value),
            'bool' => is_bool($value),
            'string' => is_string($value) && mb_check_encoding($value, 'UTF-8'),
            default => $value instanceof $type
        };
    }
}
