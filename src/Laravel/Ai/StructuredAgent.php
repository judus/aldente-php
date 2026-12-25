<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\Strict;
use Laravel\Ai\Contracts\HasStructuredOutput;

#[Strict]
final class StructuredAgent extends WorkflowAgent implements HasStructuredOutput
{
    public Fields $fields;

    public function schema(JsonSchema $schema): array
    {
        return $this->fields->schema($schema);
    }
}
