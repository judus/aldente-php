<?php

declare(strict_types=1);

namespace Werft\Graph;

use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionType;

/** Only explicit, invokable classes in the host registry are executable. */
final readonly class Operation
{
    /** @param array<string, string> $inputs
     * @param array<string, string|bool|int> $defaults */
    private function __construct(
        public string $class,
        public Node $node,
        public array $inputs,
        public array $defaults,
        public string $output,
    ) {}

    /** @param class-string $class */
    public static function describe(string $class): self
    {
        $reflection = new ReflectionClass($class);
        $attributes = $reflection->getAttributes(Node::class);
        if (count($attributes) !== 1 || ! $reflection->isInstantiable() || ! $reflection->hasMethod('__invoke')) {
            throw new LogicException("Invalid Werft node $class");
        }
        $node = $attributes[0]->newInstance();
        $method = $reflection->getMethod('__invoke');
        if (! $method->isPublic() || $method->isStatic() || $method->isVariadic()) {
            throw new LogicException("Invalid node method on $class");
        }
        $parameters = [];
        foreach ($method->getParameters() as $param) {
            if ($param->isPassedByReference()) {
                throw new LogicException('References are not allowed');
            }
            $parameters[$param->getName()] = [
                'type' => self::type($param->getType()),
                'optional' => $param->isDefaultValueAvailable(),
                'default' => $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null,
            ];
        }

        return self::signature($class, $node, $parameters, self::type($method->getReturnType()));
    }

    /** @param array<string,array{type:string,optional:bool,default:mixed}> $parameters */
    public static function signature(string $class, Node $node, array $parameters, string $output): self
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,55}_v[1-9][0-9]{0,5}$/D', $node->id) || trim($node->title) === '' || trim($node->category) === '') {
            throw new LogicException("Expected a versioned node ID, title and category on $class");
        }

        self::scalar($output);
        $inputs = $defaults = [];
        foreach ($parameters as $name => $param) {
            if (! preg_match('/^[a-z][a-zA-Z0-9_]{0,63}$/D', $name) || in_array($name, ['constructor', 'toString', 'valueOf', 'toLocaleString', 'isPrototypeOf', 'hasOwnProperty', 'propertyIsEnumerable'], true)) {
                throw new LogicException("Invalid node parameter $name");
            }
            $type = $param['type'];
            self::scalar($type);
            if (! $param['optional']) {
                $inputs[$name] = $type;

                continue;
            }
            $value = $param['default'];
            if (! self::accepts($type, $value) || (is_string($value) && self::length($value) > 120)) {
                throw new LogicException("Invalid default for $name");
            }
            $defaults[$name] = $value;
        }

        return new self($class, $node, $inputs, $defaults, $output);
    }

    private static function scalar(string $name): void
    {
        if (! in_array($name, ['string', 'int', 'bool'], true)) {
            throw new LogicException('Node signatures require string, bool or int types');
        }
    }

    private static function type(?ReflectionType $t): string
    {
        if (! $t instanceof ReflectionNamedType || $t->allowsNull()) {
            throw new LogicException('Node signatures require string, bool or int types');
        }

        return $t->getName();
    }

    public static function length(string $s): int
    {
        return intdiv(strlen(mb_convert_encoding($s, 'UTF-16LE', 'UTF-8')), 2);
    }

    /** @phpstan-assert-if-true string|int|bool $value */
    public static function accepts(string $type, mixed $value): bool
    {
        return match ($type) {
            'int' => is_int($value) && $value >= -2147483648 && $value <= 2147483647, 'bool' => is_bool($value), 'string' => is_string($value), default => false
        };
    }

    /** @return array<string, mixed> */
    public function spec(): array
    {
        $controls = $inputs = [];
        foreach ($this->inputs as $id => $signal) {
            $inputs[] = ['id' => $id, 'label' => ucfirst($id), 'signal' => $signal];
        }
        foreach ($this->defaults as $key => $initial) {
            $controls[] = ['key' => $key, 'label' => ucfirst($key), 'initial' => $initial] + match (get_debug_type($initial)) {
                'int' => ['kind' => 'integer', 'min' => -2147483648, 'max' => 2147483647],
                'bool' => ['kind' => 'toggle'],
                'string' => ['kind' => 'text'],
            };
        }

        return ['title' => $this->node->title, 'category' => $this->node->category, 'inputs' => $inputs, 'outputs' => [['id' => 'result', 'label' => 'Result', 'signal' => $this->output]], 'controls' => $controls];
    }
}
