<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;

final readonly class OpenAiResponses
{
    public function __construct(private Factory $http) {}

    /** @return array{text:string,tokens:int} */
    public function request(string $service, string $instructions, string $prompt, int $maxTokens): array
    {
        $profile = Profiles::Ai->resolve($service);
        $key = $profile['key'] ?? null;
        $model = $profile['model'] ?? null;
        if (! is_string($key) || trim($key) === '' || ! is_string($model) || trim($model) === '') {
            throw new AiRequestFailed('Configure the OpenAI key and model for the selected service on the server.');
        }
        if (trim($prompt) === '') {
            throw new AiRequestFailed('Enter a prompt or connect a text output.');
        }
        $body = ['model' => $model, 'input' => $prompt, 'max_output_tokens' => $maxTokens, 'store' => false];
        if ($instructions !== '') {
            $body['instructions'] = $instructions;
        }

        try {
            $response = $this->http->withToken($key)->acceptJson()->withoutRedirecting()
                ->connectTimeout(10)->timeout(90)->post('https://api.openai.com/v1/responses', $body);
        } catch (ConnectionException) {
            throw new AiRequestFailed('Could not reach OpenAI. Check network access before retrying.');
        }

        if (! $response->successful()) {
            $hint = match ($response->status()) {
                401, 403 => 'Check the service key and model access.',
                429 => 'Check the rate limit and available credit.',
                default => 'Check the configured model and request size.',
            };
            throw new AiRequestFailed("OpenAI returned HTTP {$response->status()}. $hint");
        }
        $output = $response->json('output');
        $tokens = $response->json('usage.total_tokens');
        if ($response->json('status') !== 'completed' || ! is_array($output) || ! is_int($tokens)) {
            throw new AiRequestFailed('OpenAI did not return a complete response. Check the output token limit.');
        }
        $parts = [];
        foreach ($output as $item) {
            if (! is_array($item) || ($item['type'] ?? null) !== 'message' || ! is_array($item['content'] ?? null)) {
                continue;
            }
            foreach ($item['content'] as $content) {
                if (is_array($content) && ($content['type'] ?? null) === 'output_text' && is_string($content['text'] ?? null)) {
                    $parts[] = $content['text'];
                }
            }
        }
        if (! $parts) {
            throw new AiRequestFailed('OpenAI returned no text. Check the prompt and model.');
        }

        return ['text' => implode('', $parts), 'tokens' => $tokens];
    }
}
