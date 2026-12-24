<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Validation;

final class TextLength
{
    public static function utf16(string $s): int
    {
        return intdiv(strlen(mb_convert_encoding($s, 'UTF-16LE', 'UTF-8')), 2);
    }
}
