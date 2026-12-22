<?php

declare(strict_types=1);

namespace Werft\Graph;

#[Node('case_v1', 'Change case', 'Text')]
final class ChangeCase
{
    public function __invoke(string $text, bool $uppercase = true): string
    {
        return $uppercase ? mb_strtoupper($text, 'UTF-8') : mb_strtolower($text, 'UTF-8');
    }
}
