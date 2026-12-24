<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

use JsonException;
use JsonSerializable;
use Maduser\Aldente\Graph\Exceptions\InvalidJson;
use stdClass;

/** A validated snapshot. Each reader gets its own decoded object tree. */
final readonly class JsonDocument implements JsonSerializable
{
    private const FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    private function __construct(private string $json) {}

    public static function parse(string $json): self
    {
        try {
            $value = json_decode($json, false, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException $e) {
            throw new InvalidJson('Invalid JSON: '.$e->getMessage(), previous: $e);
        }

        return self::fromValue($value);
    }

    public static function fromValue(mixed $value): self
    {
        try {
            $json = json_encode($value, self::FLAGS, 63);
            // PHP can encode keys beginning with NUL that it cannot decode as object properties.
            json_decode($json, false, 64, JSON_THROW_ON_ERROR);

            return new self($json);
        } catch (JsonException $e) {
            throw new InvalidJson('Cannot encode JSON: '.$e->getMessage(), previous: $e);
        }
    }

    public function jsonSerialize(): mixed
    {
        return json_decode($this->json, false, 64, JSON_THROW_ON_ERROR);
    }

    public function encode(bool $pretty = false): string
    {
        return $pretty ? json_encode($this->jsonSerialize(), self::FLAGS | JSON_PRETTY_PRINT, 63) : $this->json;
    }

    /** Resolve a JSON Pointer, preserving explicit nulls and numeric object keys. */
    public function at(string $pointer): mixed
    {
        $value = $this->jsonSerialize();
        if ($pointer === '') {
            return $value;
        }
        if (! str_starts_with($pointer, '/') || preg_match('/~(?![01])/', $pointer)) {
            throw new InvalidJson('Use a JSON pointer such as /items/0/name. Escape ~ as ~0 and / as ~1.');
        }
        foreach (explode('/', substr($pointer, 1)) as $segment) {
            $key = strtr($segment, ['~1' => '/', '~0' => '~']);
            if ($value instanceof stdClass && property_exists($value, $key)) {
                $value = $value->$key;
            } elseif (is_array($value) && array_key_exists($key, $value)) {
                $value = $value[$key];
            } else {
                throw new InvalidJson('JSON pointer did not match a value.');
            }
        }

        return $value;
    }

    public static function output(string $name): Output
    {
        return new Output($name, self::class, preview: static fn (self $document): string => $document->encode());
    }
}
