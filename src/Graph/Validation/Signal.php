<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Validation;

use Maduser\Aldente\Graph\Exceptions\InvalidNodeSchema;
use Maduser\Aldente\Graph\TypeVariable;
use Maduser\Aldente\Graph\ValueList;

final class Signal
{
    public const MAX_SAFE_INTEGER = 9_007_199_254_740_991;

    public const SCALARS = ['int', 'float', 'bool', 'string'];

    public static function checkName(string $name, string $label): void
    {
        if (! preg_match('/^[a-z][a-zA-Z0-9_]{0,63}$/D', $name) || in_array($name, ['constructor', 'toString', 'valueOf', 'toLocaleString', 'isPrototypeOf', 'hasOwnProperty', 'propertyIsEnumerable'], true) || trim($label) === '') {
            throw new InvalidNodeSchema("Invalid field name or label for $name");
        }
    }

    public static function element(string $type): ?string
    {
        return str_starts_with($type, 'list<') && str_ends_with($type, '>') ? substr($type, 5, -1) : null;
    }

    public static function checkType(string $type): void
    {
        $item = self::element($type);
        if ($item !== null) {
            self::checkType($item);

            return;
        }
        if (! in_array($type, self::SCALARS, true) && ! class_exists($type) && ! interface_exists($type)) {
            throw new InvalidNodeSchema("Unknown socket type $type");
        }
    }

    /** @return list<string> */
    public static function targets(string $type): array
    {
        $item = self::element($type);
        if ($item !== null) {
            return array_map(static fn (string $target): string => "list<$target>", self::targets($item));
        }
        if (TypeVariable::tryFrom($type) || in_array($type, self::SCALARS, true)) {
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
        $item = self::element($type);
        if ($item !== null) {
            if (! $value instanceof ValueList) {
                return false;
            }
            foreach ($value->items as $entry) {
                if (! self::accepts($item, $entry)) {
                    return false;
                }
            }

            return true;
        }

        return match ($type) {
            'int' => is_int($value) && abs($value) <= self::MAX_SAFE_INTEGER,
            'float' => is_float($value) && is_finite($value),
            'bool' => is_bool($value),
            'string' => is_string($value) && mb_check_encoding($value, 'UTF-8'),
            default => $value instanceof $type
        };
    }
}
