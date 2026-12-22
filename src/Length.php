<?php

declare(strict_types=1);

namespace Werft\Graph;

#[Node('length_v1', 'Text length', 'Text')]
final class Length
{
    public function __invoke(string $text): int
    {
        return mb_strlen($text, 'UTF-8');
    }
}
