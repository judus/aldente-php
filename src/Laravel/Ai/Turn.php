<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Maduser\Aldente\Graph\JsonDocument;

final readonly class Turn
{
    public function __construct(public Conversation $conversation, public string $text, public JsonDocument $result, public int $tokens, public JsonDocument $trace) {}
}
