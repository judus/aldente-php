<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Werft\Laravel\Workspace\Identity as Actor;

abstract class WerftTool extends Tool
{
    protected bool $readOnly = true;

    protected bool $destructive = false;

    public function shouldRegister(): bool
    {
        return auth()->guard()->check() && Ability::Read->allowed();
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => $this->readOnly, 'destructiveHint' => $this->destructive];
    }

    public function toArray(): array
    {
        $spec = parent::toArray();
        $spec['inputSchema']['additionalProperties'] = false;

        return $spec;
    }

    /** @return array<string,mixed> */
    abstract protected function execute(Arguments $args, Actor $actor): array;

    final public function handle(Request $request): ResponseFactory
    {
        try {
            $actor = Actor::current();
            Gate::authorize(Ability::Read);

            $schema = $this->toArray()['inputSchema'] ?? throw new \LogicException;
            $data = json_decode(json_encode((object) $request->all(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), false, 128, JSON_THROW_ON_ERROR);
            if (! $data instanceof \stdClass) {
                throw new \LogicException;
            }
            if (($data->arguments ?? null) === []) {
                $data->arguments = new \stdClass;
            }
            $args = Arguments::parse($data, $schema, $this->name());
            $result = $this->execute($args, $actor);

            return Response::structured($result);
        } catch (\Throwable $e) {
            return Diagnostics::explain($e, $this->name())->response();
        }
    }
}
