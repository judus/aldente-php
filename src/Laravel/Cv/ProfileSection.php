<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Cv;

use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;
use stdClass;

enum ProfileSection: string
{
    case Intro = 'intro text';
    case Stack = 'tech-stack';
    case Agents = 'Agentic Development';
    case Education = 'Education';
    case Languages = 'Languages';
    case About = 'About me';

    public function field(): string
    {
        return match ($this) {
            self::Intro => 'experience_and_focus',
            self::Stack => 'technical_stack',
            self::Agents => 'agentic_systems',
            self::Education => 'education',
            self::Languages => 'languages',
            self::About => 'about_me',
        };
    }

    /** @return non-empty-list<self> */
    public static function ordered(stdClass $source, string $input): array
    {
        $available = [];
        foreach (self::cases() as $section) {
            $value = $source->{$section->field()} ?? null;
            if ((is_array($value) || $value instanceof stdClass) && (array) $value !== []) {
                $available[$section->value] = $section;
            }
        }
        $names = trim($input) === '' ? array_keys($available) : JsonDocument::parse($input)->jsonSerialize();
        if (! is_array($names) || ! array_is_list($names) || ! $names) {
            throw new InvalidEdition('Provide a non-empty JSON list of profile sections.');
        }
        $order = [];
        foreach ($names as $name) {
            if (! is_string($name) || ! isset($available[$name]) || isset($order[$name])) {
                throw new InvalidEdition('Use each available profile section at most once. Choose from '.implode(', ', array_keys($available)).'.');
            }
            $order[$name] = $available[$name];
        }

        return array_values($order);
    }
}
