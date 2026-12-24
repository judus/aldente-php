<?php

declare(strict_types=1);

namespace Werft\Graph\Validation;

use JsonException;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\Validator;
use stdClass;
use Werft\Graph\Exceptions\SchemaLoadException;

/** Loads a packaged JSON schema once per validator. */
final readonly class DocumentSchema
{
    private Validator $validator;

    private stdClass $schema;

    public function __construct(string $path)
    {
        $json = file_get_contents($path);
        if ($json === false) {
            throw new SchemaLoadException("Cannot read schema $path");
        }
        try {
            $schema = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new SchemaLoadException("Cannot decode schema $path", previous: $e);
        }
        if (! $schema instanceof stdClass) {
            throw new SchemaLoadException("Expected a JSON schema object in $path");
        }
        $this->validator = new Validator;
        $this->schema = $schema;
    }

    public function error(mixed $document): ?string
    {
        $error = $this->validator->validate($document, $this->schema)->error();

        return $error ? self::diagnostic($error) : null;
    }

    public static function diagnostic(ValidationError $error): string
    {
        $format = new ErrorFormatter;
        while (($child = $error->subErrors()[0] ?? null) instanceof ValidationError) {
            $error = $child;
        }

        return $format->formatErrorKey($error).' '.$format->formatErrorMessage($error);
    }
}
