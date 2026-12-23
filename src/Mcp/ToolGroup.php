<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Workspace\Identity;

abstract class ToolGroup extends WerftTool
{
    /** @var list<class-string<WerftTool>> */
    protected array $tools;

    /** @return array<string,WerftTool> */
    final public function availableTools(): array
    {
        $available = [];
        foreach ($this->tools as $class) {
            $tool = app($class);
            if ($tool->eligibleForRegistration()) {
                $available[$tool->name()] = $tool;
            }
        }

        return $available;
    }

    public function shouldRegister(): bool
    {
        return parent::shouldRegister() && $this->availableTools() !== [];
    }

    public function schema(JsonSchema $schema): array
    {
        return ['operation' => $schema->string()->enum(array_keys($this->availableTools()))->required(),
            'arguments' => $schema->object()->description('See get_documentation with topic tools.<operation>.')];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $name = $args->string('operation');
        $tool = $this->availableTools()[$name] ?? throw new AuthorizationException;
        try {
            return $tool->invoke($args->object('arguments'), $actor);
        } catch (\Throwable $error) {
            throw Diagnostics::explain($error, $name);
        }
    }
}
