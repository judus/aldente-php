<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp;

use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

final class AgentException extends \RuntimeException
{
    /** @param array<string,string|int|null> $context */
    public function __construct(
        public readonly string $reason,
        string $message,
        public readonly string $correction,
        public readonly string $topic,
        public readonly RetryPolicy $retry = RetryPolicy::CorrectInput,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    public function response(): ResponseFactory
    {
        $message = mb_substr(mb_scrub($this->getMessage()), 0, 650);
        $text = "$this->reason — $message $this->correction Read get_documentation(topic=\"$this->topic\"). ".$this->retry->advice();

        return Response::make(Response::error($text))->withStructuredContent(['error' => [
            'code' => $this->reason, 'message' => $message, 'correction' => $this->correction,
            'topic' => $this->topic, 'retry' => $this->retry->value, 'context' => (object) $this->context,
        ]]);
    }
}
