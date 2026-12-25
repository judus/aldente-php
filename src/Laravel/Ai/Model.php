<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Laravel\Ai\AiManager;
use Laravel\Ai\Providers\OpenAiProvider;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use Maduser\Aldente\Laravel\Services\Profiles;

/** The graph carries an alias. Credentials are resolved only at a provider boundary. */
final readonly class Model
{
    public string $name;

    public ?string $embedding;

    public ?int $inputRate;

    public ?int $outputRate;

    public function __construct(public string $service)
    {
        $profile = Profiles::Ai->resolve($service);
        if (! is_string($profile['model'] ?? null) || trim($profile['model']) === '') {
            throw new AiRequestFailed('Configure the OpenAI key and model for the selected service on the server.');
        }
        $this->name = $profile['model'];
        $embedding = $profile['embedding_model'] ?? null;
        if ($embedding !== null && (! is_string($embedding) || trim($embedding) === '')) {
            throw new AiRequestFailed('Configure a valid embedding model.');
        }
        $this->embedding = $embedding;
        $this->inputRate = self::rate($profile['input_micros'] ?? null);
        $this->outputRate = self::rate($profile['output_micros'] ?? null);
        if (($this->inputRate === null) !== ($this->outputRate === null)) {
            throw new AiRequestFailed('Set both input and output rates in micro-USD per thousand tokens.');
        }
    }

    private static function rate(mixed $v): ?int
    {
        if ($v === null) {
            return null;
        }
        if (! is_int($v) || $v < 0 || $v > 10000000) {
            throw new AiRequestFailed('Use integer micro-USD rates per thousand tokens.');
        }

        return $v;
    }

    public function provider(AiManager $manager): OpenAiProvider
    {
        $key = Profiles::Ai->resolve($this->service)['key'] ?? null;
        if (! is_string($key) || trim($key) === '') {
            throw new AiRequestFailed('Configure the OpenAI key and model for the selected service on the server.');
        }

        return $manager->createOpenaiDriver(['name' => $this->service, 'driver' => 'openai', 'key' => $key, 'store' => false]);
    }
}
