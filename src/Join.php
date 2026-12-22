<?php

declare(strict_types=1);

namespace Werft\Graph;

#[Node('join_v1', 'Join text', 'Text')]
final class Join
{
    public function __invoke(string $first, string $second, string $separator = ' '): string
    {
        return $first.$separator.$second;
    }
}
