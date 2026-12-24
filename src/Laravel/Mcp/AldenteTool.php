<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp;

use Illuminate\Auth\Access\AuthorizationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use Maduser\Aldente\Laravel\Workspace\Identity;

abstract class AldenteTool extends Tool
{
    /** @var list<Ability> Additional permissions beyond the mandatory read gate. */
    protected array $abilities = [];

    protected bool $readOnly = true;

    protected bool $destructive = false;

    public function shouldRegister(): bool
    {
        if (! auth()->guard()->check() || ! Ability::Read->allowed()) {
            return false;
        }

        foreach ($this->abilities as $ability) {
            if (! $ability->allowed()) {
                return false;
            }
        }

        return true;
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
    abstract protected function execute(Arguments $args, Identity $actor): array;

    final public function handle(Request $request): ResponseFactory
    {
        try {
            if (! $this->shouldRegister()) {
                throw new AuthorizationException;
            }

            $actor = Identity::current();
            $data = json_decode(json_encode((object) $request->all(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), false, 128, JSON_THROW_ON_ERROR);
            if (! $data instanceof \stdClass) {
                throw new \LogicException;
            }

            $schema = $this->toArray()['inputSchema'] ?? throw new \LogicException;
            $args = Arguments::parse($data, $schema, $this->name());

            return Response::structured($this->execute($args, $actor));
        } catch (\Throwable $e) {
            return Diagnostics::explain($e, $this->name())->response();
        }
    }
}
