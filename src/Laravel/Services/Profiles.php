<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Services;

use Illuminate\Support\Facades\Config;
use Maduser\Aldente\Laravel\Exceptions\StudioConfigurationException;
use Maduser\Aldente\UI\Dropdown;

/** Only stable aliases and display labels cross the catalog boundary. */
enum Profiles: string
{
    case Databases = 'aldente.databases';
    case Ai = 'aldente.ai_services';

    public function dropdown(string $field): Dropdown
    {
        $labels = [];
        foreach (Config::array($this->value) as $id => $profile) {
            if (! is_string($id) || ! preg_match('/^[a-z][a-z0-9_-]{0,63}$/D', $id) || ! is_array($profile)
                || ! is_string($profile['label'] ?? null) || trim($profile['label']) === '') {
                throw new StudioConfigurationException("Expected named profiles with labels in {$this->value}.");
            }
            $labels[$id] = $profile['label'];
        }
        if (! $labels) {
            throw new StudioConfigurationException("Configure at least one profile in {$this->value} before registering this node.");
        }

        return new Dropdown($field, $labels, array_key_first($labels));
    }

    /** @return array<array-key,mixed> */
    public function resolve(string $id): array
    {
        $profile = Config::array($this->value)[$id] ?? null;
        if (! is_array($profile)) {
            throw new StudioConfigurationException("Unknown profile in {$this->value}.");
        }

        return $profile;
    }
}
