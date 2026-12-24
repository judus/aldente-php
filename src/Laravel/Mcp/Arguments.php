<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp;

use Maduser\Aldente\Graph\Validation\DocumentSchema;
use Opis\JsonSchema\Validator;
use stdClass;

/** Preserve the JSON distinction between empty objects and lists for the graph compiler. */
final readonly class Arguments
{
    private function __construct(private stdClass $data) {}

    /** @param array<string,mixed> $schema */
    public static function parse(stdClass $data, array $schema, string $tool): self
    {

        // Laravel MCP decodes arguments as associative arrays.
        foreach (['inputs', 'breakpoints', 'values'] as $map) {
            if (($data->$map ?? null) === []) {
                $data->$map = new stdClass;
            }
        }
        if (($data->document ?? null) instanceof stdClass) {
            $doc = $data->document;
            self::restoreValues($doc->root ?? null);
            if (is_array($doc->definitions ?? null)) {
                foreach ($doc->definitions as $d) {
                    if ($d instanceof stdClass) {
                        self::restoreValues($d->graph ?? null);
                    }
                }
            }
        }
        $error = (new Validator)->validate($data, json_encode($schema, JSON_THROW_ON_ERROR))->error();
        if ($error) {
            throw new AgentException(
                'INVALID_ARGUMENTS',
                DocumentSchema::diagnostic($error),
                'Use the exact argument names, required fields and JSON types shown in the tool reference.',
                'tools.'.$tool,
            );
        }

        return new self($data);
    }

    private static function restoreValues(mixed $graph): void
    {
        if (! $graph instanceof stdClass || ! is_array($graph->nodes ?? null)) {
            return;
        }
        foreach ($graph->nodes as $node) {
            if ($node instanceof stdClass && ($node->values ?? null) === []) {
                $node->values = new stdClass;
            }
        }
    }

    public function has(string $key): bool
    {
        return property_exists($this->data, $key);
    }

    public function optional(string $name): ?string
    {
        $v = $this->data->$name ?? null;
        if ($v === null || is_string($v)) {
            return $v;
        }
        throw new \LogicException($name);
    }

    public function string(string $name): string
    {
        return $this->optional($name) ?? throw new \LogicException($name);
    }

    public function number(string $name, int $default = 0): int
    {
        $v = $this->data->$name ?? $default;

        return is_int($v) || is_float($v) ? (int) $v : throw new \LogicException($name);
    }

    public function object(string $name): stdClass
    {
        $v = $this->data->$name ?? new stdClass;

        return $v instanceof stdClass ? $v : throw new \LogicException($name);
    }
}
