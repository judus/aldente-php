<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Graph\Validation\Signal;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use stdClass;

/** A closed, required object. The same declaration drives SDK generation and local validation. */
final readonly class Fields
{
    /** @var array<string,string> */
    public array $types;

    public function __construct(string $description)
    {
        $fields = JsonDocument::parse($description)->jsonSerialize();
        if (! $fields instanceof stdClass) {
            throw new AiRequestFailed('Use a JSON object of output names and types.');
        }
        $types = [];
        foreach (get_object_vars($fields) as $name => $type) {
            if (! is_string($name) || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', $name) || ! is_string($type) || ! in_array($type, ['string', 'int', 'float', 'bool', 'string[]', 'int[]'], true)) {
                throw new AiRequestFailed('Use named string, int, float, bool, string[] or int[] fields.');
            }
            $types[$name] = $type;
        }
        $this->types = $types;
    }

    /** @return array<string,Type> */
    public function schema(JsonSchema $schema): array
    {
        $fields = [];
        foreach ($this->types as $name => $type) {
            $fields[$name] = (match ($type) {
                'string' => $schema->string(),
                'int' => $schema->integer(),
                'bool' => $schema->boolean(),
                'float' => $schema->number(),
                'string[]' => $schema->array()->items($schema->string()),
                'int[]' => $schema->array()->items($schema->integer()),
            })->required();
        }

        return $fields;
    }

    public function validate(JsonDocument $result): void
    {
        $obj = $result->jsonSerialize();
        if (! $obj instanceof stdClass || array_diff_key((array) $obj, $this->types)) {
            throw new AiRequestFailed('Expected exactly the declared output fields.');
        }
        foreach ($this->types as $key => $type) {
            $value = $obj->$key ?? null;
            $list = str_ends_with($type, '[]');
            if ($list && (! is_array($value) || ! array_is_list($value))) {
                throw new AiRequestFailed("Expected a list for $key.");
            }
            foreach ($list ? $value : [$value] as $item) {
                if (! Signal::accepts(rtrim($type, '[]'), $item) && ! ($type === 'float' && is_int($item))) {
                    throw new AiRequestFailed("Expected $type for $key.");
                }
            }
        }
    }
}
