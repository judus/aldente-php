<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Services;

use Illuminate\Http\Client\RequestException;
use Laravel\Ai\AiManager;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Gateway\StepContext;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Messages\UserMessage;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;

final readonly class OpenAiResponses
{
    public function __construct(private AiManager $ai) {}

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
        $provider = $this->ai->createOpenaiDriver([
            'name' => $service, 'driver' => 'openai', 'key' => $key, 'store' => false,
        ]);
        try {
            $step = $provider->textGateway()->generateTextStep(
                $provider, $model, $instructions, [new UserMessage($prompt)], [], null,
                new TextGenerationOptions(maxTokens: $maxTokens), 90, new StepContext,
            );
        } catch (RateLimitedException) {
            throw new AiRequestFailed('OpenAI rate limit reached. Check your quota and retry later.');
        } catch (AiException) {
            throw new AiRequestFailed('OpenAI request failed. Check the service, model and available credit.');
        } catch (RequestException $error) {
            $status = $error->response->status();
            $hint = match ($status) {
                401, 403 => 'Check the service key and model access.',
                429 => 'Check the rate limit and available credit.',
                default => 'Check the configured model and request size.',
            };
            throw new AiRequestFailed("OpenAI returned HTTP {$status}. $hint");
        }
        // The SDK exposes only the first text part. Keep every output part and billed total.
        $response = $step->raw;
        if ($response === null) {
            throw new AiRequestFailed('Missing OpenAI response.');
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
