<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Config;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Maduser\Aldente\Graph\Execution\Composition;
use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Graph\Validation\Signal;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;

final readonly class CompositionTool implements Tool
{
    private Fields $fields;

    public function __construct(private Composition $body, private string $name, private string $description)
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $name) || trim($description) === '') {
            throw new AiRequestFailed('Set a lowercase tool name and describe its purpose.');
        }
        $allowed = Config::array('aldente.tool_nodes', []);
        foreach ($body->plan->steps as $step) {
            if (! in_array($step->operation->class, $allowed, true)) {
                throw new AiRequestFailed("The host has not allowed {$step->operation->schema->name} in agent tools.");
            }
        }
        if (! $body->plan->outputs) {
            throw new AiRequestFailed('Expose at least one composition output.');
        }
        foreach ([...array_values($body->plan->inputs), ...array_values($body->plan->outputs)] as $port) {
            if (! in_array($port->type, Signal::SCALARS, true)) {
                throw new AiRequestFailed('Expose only scalar ports to the model.');
            }
        }
        $this->fields = new Fields(JsonDocument::fromValue((object) array_map(static fn ($port) => $port->type, $body->plan->inputs))->encode());
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function schema(JsonSchema $schema): array
    {
        return $this->fields->schema($schema);
    }

    public function handle(Request $request): string
    {
        $args = $request->all();
        $this->fields->validate(JsonDocument::fromValue((object) $args));
        $result = JsonDocument::fromValue((object) $this->body->call($args))->encode();
        if (strlen($result) > 32768) {
            throw new AiRequestFailed('Limit tool results to 32 KiB.');
        }

        return $result;
    }
}
