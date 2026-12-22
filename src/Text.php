<?php

declare(strict_types=1);

namespace Werft\Graph;

#[Node('text_v1', 'Text', 'Text')]
final class Text
{
    public function __invoke(string $text = ''): string
    {
        return $text;
    }
}
