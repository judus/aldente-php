<?php

declare(strict_types=1);
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\AiServiceProvider;
use Maduser\Aldente\Graph\Exceptions\WorkflowFailed;
use Maduser\Aldente\Graph\Execution\Runner;
use Maduser\Aldente\Graph\Nodes\Flow\RepeatUntil;
use Maduser\Aldente\Graph\Nodes\Text\ChangeCase;
use Maduser\Aldente\Laravel\AldenteServiceProvider;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use Maduser\Aldente\Laravel\Nodes\Ai;
use Orchestra\Testbench\TestCase;

final class AgentTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [AldenteServiceProvider::class, AiServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Config::set('aldente.ai_services', ['test' => ['label' => 'Fake', 'model' => 'offline', 'key' => 'fake-key', 'input_micros' => 1000, 'output_micros' => 2000]]);
        foreach ([Ai\AiModel::class, Ai\StartConversation::class, Ai\Agent::class] as $node) {
            Config::push('aldente.nodes', $node);
        }
    }

    private function graph(int $budget = 500): mixed
    {
        return json_decode(<<<JSON
{"format":1,"definitions":[],"root":{"nodes":[
{"id":"m","type":"ai_model_v1","values":{},"position":{"x":0,"y":0}},
{"id":"c","type":"conversation_v1","values":{"tokens":$budget},"position":{"x":1,"y":0}},
{"id":"a","type":"ai_agent_v1","values":{"prompt":"first"},"position":{"x":2,"y":0}},
{"id":"b","type":"ai_agent_v1","values":{"prompt":"second"},"position":{"x":3,"y":0}}
],"cables":[
{"from":{"node":"m","port":"model"},"to":{"node":"c","port":"model"}},
{"from":{"node":"c","port":"conversation"},"to":{"node":"a","port":"chat"}},
{"from":{"node":"a","port":"conversation"},"to":{"node":"b","port":"chat"}}
]},"interface":{"inputs":[],"parameters":[],"outputs":[{"id":"trace","target":{"node":"b","port":"trace"}}]}}
JSON, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array<string,mixed> */
    private function reply(string $text): array
    {
        return ['status' => 'completed', 'model' => 'offline', 'usage' => ['input_tokens' => 70, 'output_tokens' => 30], 'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $text]]]]];
    }

    public function test_each_run_has_one_isolated_history_and_shared_ledger(): void
    {
        Http::fakeSequence()->push($this->reply('secret-1'))->push($this->reply('ok'))->push($this->reply('secret-2'))->push($this->reply('ok'));
        $runner = app(Runner::class);
        foreach ([1, 2] as $n) {
            $result = $runner->run($this->graph());
            self::assertStringContainsString('"conversationMicroUsd":260', (string) $result[0]['value']);
        }
        $requests = [];
        foreach (Http::recorded() as $pair) {
            self::assertIsArray($pair);
            $request = $pair[0];
            self::assertInstanceOf(Request::class, $request);
            $requests[] = json_encode($request->data(), JSON_THROW_ON_ERROR);
        }
        self::assertStringContainsString('secret-1', $requests[1]);
        self::assertStringNotContainsString('secret-1', $requests[2].$requests[3]);
        self::assertStringContainsString('secret-2', $requests[3]);
        self::assertStringContainsString('"store":false', $requests[0]);
    }

    public function test_budget_blocks_second_agent_before_dispatch(): void
    {
        Http::fakeSequence()->push($this->reply('answer'));
        try {
            app(Runner::class)->run($this->graph(100));
            self::fail('Exceeded budget');
        } catch (AiRequestFailed $e) {
            self::assertStringContainsString('budget exhausted', $e->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_tool_is_authorized_before_dispatch_and_replayed_by_sdk(): void
    {
        Config::push('aldente.nodes', Ai\Tool::class);
        $workflow = json_decode((string) file_get_contents(__DIR__.'/../../examples/agent-tool.json'), flags: JSON_THROW_ON_ERROR);
        $runner = app(Runner::class);
        try {
            $runner->run($workflow);
            self::fail('Tool accepted without permission');
        } catch (AiRequestFailed $e) {
            self::assertStringContainsString('not allowed', $e->getMessage());
        }
        Http::assertNothingSent();
        Config::set('aldente.tool_nodes', [ChangeCase::class]);
        $call = $this->reply('');
        $call['output'] = [['type' => 'function_call', 'name' => 'normalize', 'arguments' => '{"text":"ocean"}', 'id' => 'fc_1', 'call_id' => 'call_1', 'status' => 'completed']];
        Http::fakeSequence()->push($call)->push($this->reply('done'));
        self::assertSame('done', $runner->run($workflow)[0]['value']);
        Http::assertSent(static fn (Request $request): bool => str_contains($request->body(), 'OCEAN'));
    }

    public function test_repeat_until_carries_the_previous_result_and_fails_closed_on_limit(): void
    {
        Config::push('aldente.nodes', RepeatUntil::class);
        $workflow = json_decode((string) file_get_contents(__DIR__.'/../../examples/repeat-until.json'), flags: JSON_THROW_ON_ERROR);
        $runner = app(Runner::class);
        self::assertSame(['aaa', 2], array_column($runner->run($workflow), 'value'));
        $this->expectException(WorkflowFailed::class);
        $runner->run($workflow, ['limit' => 1]);
    }
}
