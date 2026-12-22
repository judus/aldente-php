<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Workspace\Identity;

abstract class OperationTool extends WerftTool
{
    /** @var list<class-string<Operation>> */
    protected array $operations;

    /** @return array<string,Operation> */
    final public function available(): array
    {
        $available = [];
        foreach ($this->operations as $class) {
            $op = new $class;
            if ($op->available()) {
                $available[$op->name()] = $op;
            }
        }

        return $available;
    }

    public function shouldRegister(): bool
    {
        return parent::shouldRegister() && count($this->available()) > 0;
    }

    public function schema(JsonSchema $schema): array
    {
        return ['operation' => $schema->string()->enum(array_keys($this->available()))->required(),
            'arguments' => $schema->object()->description('See get_documentation with topic tools.<operation>.')];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $name = $args->string('operation');
        $op = $this->available()[$name] ?? throw new AuthorizationException;
        try {
            return $op->execute(Arguments::parse($args->object('arguments'), $op->inputSchema(), $name), $actor);
        } catch (\Throwable $error) {
            throw Diagnostics::explain($error, $name);
        }
    }
}
