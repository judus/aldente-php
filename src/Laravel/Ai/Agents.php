<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Illuminate\Http\Client\HttpClientException;
use Laravel\Ai\AiManager;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\Data\FinishReason;
use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;

final readonly class Agents
{
    public function __construct(private AiManager $manager) {}

    public function ask(Conversation $chat, string $instructions, string $prompt, Fields $fields, int $limit = 2048, int $steps = 1): Turn
    {
        if (trim($prompt) === '') {
            throw new AiRequestFailed('Provide an agent prompt.');
        }
        $model = $chat->budget->model;
        $provider = $model->provider($this->manager);
        $before = $chat->budget->cost();
        $files = $chat->attachments->files ?? [];
        $args = [$instructions, $chat->messages, array_values($chat->tools)];
        if ($fields->types) {
            $agent = new StructuredAgent(...$args);
            $agent->fields = $fields;
        } else {
            $agent = new WorkflowAgent(...$args);
        }
        $agent->configure($chat->budget, $limit, $steps);
        try {
            $response = $provider->prompt(new AgentPrompt($agent, $prompt, $files, $provider, $model->name, 90));
        } catch (AiException|HttpClientException|\JsonException $error) {
            throw new AiRequestFailed('Agent request failed. Check the provider, structured fields, tool arguments and token limit.');
        }
        if ($response->steps->last()?->finishReason !== FinishReason::Stop || trim($response->text) === '') {
            throw new AiRequestFailed('No final answer. Check step and token limits.');
        }
        $result = $fields->types ? JsonDocument::parse($response->text) : JsonDocument::fromValue($response->text);
        if ($fields->types) {
            $fields->validate($result);
        }
        $messages = [...$chat->messages, new UserMessage($prompt), ...array_values($response->messages->all())];
        $next = new Conversation($chat->budget, $messages);
        $tools = [];
        foreach ($response->toolResults as $tool) {
            if (! $tool->successful()) {
                throw new AiRequestFailed('Agent tool failed. Inspect the composition and arguments.');
            }
            $tools[] = ['name' => $tool->name, 'arguments' => $tool->arguments, 'result' => $tool->result];
        }
        $trace = JsonDocument::fromValue([
            'model' => $model->name,
            'usage' => $response->usage,
            'estimatedMicroUsd' => $before === null ? null : $chat->budget->cost() - $before,
            'conversationTokens' => $chat->budget->tokens(),
            'conversationMicroUsd' => $chat->budget->cost(),
            'instructions' => $instructions,
            'prompt' => $prompt,
            'attachments' => count($files),
            'response' => $response->text,
            'tools' => $tools,
            'steps' => $response->steps->count(),
        ]);

        return new Turn($next, $response->text, $result, $response->usage->totalTokens(), $trace);
    }
}
