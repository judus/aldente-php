<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Results;

use DateTimeInterface;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;

/** A user-chosen path, relative to the owner's private results folder. */
final class ResultPath
{
    public static function relative(string $owner, string $name): string
    {
        return 'aldente/results/'.$owner.'/'.$name;
    }

    public static function render(string $pattern, DateTimeInterface $time, string $uuid): string
    {
        $path = preg_replace_callback('/<([^<>]+)>/', static function (array $match) use ($time, $uuid): string {
            if ($match[1] === 'UUID') {
                return $uuid;
            }
            if (! preg_match('/^(?:YYYY|MM|DD|HH|mm|ss|[-_. ])+$/D', $match[1])) {
                throw new InvalidGraph('Unknown filename token. Use <DD-MM-YYYY>, <HH-mm-ss> or <UUID>.');
            }

            return strtr($match[1], [
                'YYYY' => $time->format('Y'), 'MM' => $time->format('m'), 'DD' => $time->format('d'),
                'HH' => $time->format('H'), 'mm' => $time->format('i'), 'ss' => $time->format('s'),
            ]);
        }, $pattern);
        if ($path === null || strlen($path) > 640 || str_ends_with(strtolower($path), '.aldente.json')) {
            throw new InvalidGraph('Invalid or reserved result filename.');
        }
        foreach (explode('/', $path) as $part) {
            if (! preg_match('/^[\pL\pN_-][\pL\pN_. -]*$/uD', $part) || strlen($part) > 180 || rtrim($part, '. ') !== $part) {
                throw new InvalidGraph('Use a relative filename such as reports/mytext-<DD-MM-YYYY>.txt. Empty names, absolute paths and parent directories are invalid.');
            }
        }

        return $path;
    }
}
