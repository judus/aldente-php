<?php

declare(strict_types=1);

namespace Werft\Graph;

interface ExecutionContextInterface
{
    public function nodeId(): string;

    public function isConnected(string $input): bool;
}
