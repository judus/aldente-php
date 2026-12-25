<?php

declare(strict_types=1);
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\AiServiceProvider;
use Maduser\Aldente\Graph\Exceptions\WorkflowFailed;
use Maduser\Aldente\Graph\Execution\ExecutionContext;
use Maduser\Aldente\Graph\Execution\Frame;
use Maduser\Aldente\Graph\Execution\Runner;
use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Graph\Nodes\Text\ChangeCase;
use Maduser\Aldente\Graph\PdfDocument;
use Maduser\Aldente\Laravel\Ai\Model;
use Maduser\Aldente\Laravel\Ai\WorkflowNodes;
use Maduser\Aldente\Laravel\AldenteServiceProvider;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;
use Maduser\Aldente\Laravel\Exceptions\RunCancelled;
use Maduser\Aldente\Laravel\Execution\InspectionTrace;
use Maduser\Aldente\Laravel\Nodes\Ai\Embeddings;
use Maduser\Aldente\Laravel\Nodes\Ai\SemanticSearch;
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
        foreach ([...WorkflowNodes::AGENTS, ...WorkflowNodes::DOCUMENTS, ...WorkflowNodes::CV] as $node) {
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

        $workflow = json_decode((string) file_get_contents(__DIR__.'/../../examples/repeat-until.json'), flags: JSON_THROW_ON_ERROR);
        $runner = app(Runner::class);
        self::assertSame(['aaa', 2], array_column($runner->run($workflow), 'value'));
        $this->expectException(WorkflowFailed::class);
        $runner->run($workflow, ['limit' => 1]);
    }

    public function test_cv_uses_exact_source_strings_and_never_applies_recommendations(): void
    {
        $doc = json_decode((string) file_get_contents(__DIR__.'/../../examples/cv-studio.json'), flags: JSON_THROW_ON_ERROR);
        $plan = '{"profile":"profile-1","projects":["professional-0-0","professional-1-0","personal-1-0"],"employment":["job-0","job-1"],"font":11,"margin":43}';
        $revised = str_replace(['professional-0-0', '"margin":43'], ['professional-0-1', '"margin":38'], $plan);
        Http::fakeSequence()->push($this->reply('{"requirements":["Laravel"],"preferred":[]}'))
            ->push($this->reply($plan))
            ->push($this->reply('{"approve":false,"feedback":"Use the shorter Soundings description","recommendations":[]}'))
            ->push($this->reply($revised))
            ->push($this->reply('{"approve":true,"feedback":"Fits","recommendations":["Ask for metric XYZ"]}'));
        Config::set('app.key', str_repeat('K', 32));
        $capture = new InspectionTrace('cv-test');
        $visited = [];
        try {
            app(Runner::class)->run($doc, [], static function (Frame $frame) use (&$visited, $capture): void {
                if (! $frame->outputs) {
                    return;
                }
                $capture->record($frame);
                $visited[] = $frame->id;
                $out = $frame->outputs;
                if ($frame->id === 'proof') {
                    self::assertSame(2, $out['iterations']);
                }
                if ($frame->id === 'release') {
                    self::assertInstanceOf(JsonDocument::class, $out['document']);
                    self::assertSame('I built a Laravel ingestion queue for buoy telemetry.', $out['document']->at('/projects/professional/0/description'));
                    self::assertStringNotContainsString('XYZ', $out['document']->encode());
                    self::assertStringNotContainsString('Harbour Light', $out['document']->encode());
                    self::assertIsString($out['report']);
                    self::assertStringContainsString('XYZ', $out['report']);
                }
                if ($frame->id === 'preview') {
                    self::assertTrue($frame->inputs['pause']);
                    self::assertInstanceOf(PdfDocument::class, $out['pdf']);
                    self::assertGreaterThan(3000, strlen($out['pdf']->bytes));
                    $inspection = $frame->inspect();
                    self::assertSame(PdfDocument::class, $inspection['types']['inputs']['document']);
                    self::assertSame(PdfDocument::class, $inspection['types']['outputs']['pdf']);
                    self::assertSame('bool', $inspection['types']['controls']['pause']);
                    self::assertSame('PDF · '.strlen($out['pdf']->bytes).' bytes', $inspection['values']['outputs']['pdf']);
                    self::assertStringNotContainsString('%PDF-', json_encode($inspection, JSON_THROW_ON_ERROR));
                    throw new RunCancelled('Stop at manual review');
                }
            });
            self::fail('Expected manual review.');
        } catch (RunCancelled $e) {
            self::assertSame('Stop at manual review', $e->getMessage());
        }
        $capture->publish();
        $record = json_encode(InspectionTrace::read('cv-test'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Pass 2 · complete', $record);
        self::assertStringContainsString('ConversationTokens', $record);
        self::assertStringNotContainsString('fake-key', $record);
        self::assertStringNotContainsString('JVBER', $record);
        self::assertContains('report', $visited);
        self::assertNotContains('save', $visited);
        Http::assertSentCount(5);
        foreach ([1, 3] as $index) {
            $request = data_get(Http::recorded(), "$index.0");
            self::assertInstanceOf(Request::class, $request);
            $properties = data_get($request->data(), 'text.format.schema.properties');
            self::assertSame(['profile-0', 'profile-1'], data_get($properties, 'profile.enum'));
            self::assertSame(['personal-0-0', 'personal-1-0', 'professional-0-0', 'professional-0-1', 'professional-1-0', 'professional-2-0'], data_get($properties, 'projects.items.enum'));
            self::assertSame(['job-0', 'job-1'], data_get($properties, 'employment.items.enum'));
        }
        Http::assertNotSent(static fn (Request $request): bool => data_get($request->data(), 'text.format.strict') !== true
            || data_get($request->data(), 'text.format.schema.additionalProperties') !== false);
        Http::assertSent(static fn (Request $request): bool => str_contains($request->body(), 'input_file') && str_contains($request->body(), 'JVBER'));
    }

    public function test_model_cannot_supply_a_new_sentence_or_select_two_versions(): void
    {
        $doc = json_decode((string) file_get_contents(__DIR__.'/../../examples/cv-studio.json'), flags: JSON_THROW_ON_ERROR);
        $sequence = Http::fakeSequence();
        foreach (['"Soundings"' => AiRequestFailed::class, '"professional-0-0","professional-0-1"' => InvalidEdition::class] as $ids => $exception) {
            $sequence->push($this->reply('{"requirements":[],"preferred":[]}'))
                ->push($this->reply('{"profile":"profile-0","projects":['.$ids.'],"employment":[],"font":11,"margin":43}'));
            try {
                app(Runner::class)->run($doc);
                self::fail('Invalid source selection accepted');
            } catch (AiRequestFailed|InvalidEdition $e) {
                self::assertInstanceOf($exception, $e);
                self::assertStringNotContainsString('Soundings', $e->getMessage());
                self::assertStringContainsString('project', $e->getMessage());
            }
        }
        Http::assertSentCount(4);
    }

    public function test_embedding_search_preserves_exact_text_and_alignment(): void
    {
        Config::set('aldente.ai_services.test.embedding_model', 'fake-embedding');
        Http::fakeSequence()->push(['data' => [
            ['index' => 1, 'embedding' => [0.0, 1.0]],
            ['index' => 2, 'embedding' => [1.0, 0.0]],
            ['index' => 0, 'embedding' => [1.0, 0.0]],
        ], 'usage' => ['prompt_tokens' => 9]]);
        $context = new ExecutionContext('embed', ['model' => new Model('test'), 'query' => 'sea', 'dimensions' => 2, 'texts' => JsonDocument::fromValue(['Sky', 'Ocean'])], []);
        $index = app(Embeddings::class)->execute($context);
        self::assertSame(9, $index['tokens']);
        $result = (new SemanticSearch)->execute(new ExecutionContext('search', ['index' => $index['index'], 'limit' => 1], []));
        self::assertInstanceOf(JsonDocument::class, $result['matches']);
        self::assertSame('Ocean', $result['matches']->at('/0/text'));
        self::assertSame(1, $result['matches']->at('/0/index'));
    }

    public function test_approval_cannot_override_page_limit(): void
    {
        $doc = json_decode((string) file_get_contents(__DIR__.'/../../examples/cv-studio.json'), flags: JSON_THROW_ON_ERROR);
        $plan = '{"profile":"profile-0","projects":["professional-0-0"],"employment":[],"font":11,"margin":43}';
        Http::fakeSequence()->push($this->reply('{"requirements":[],"preferred":[]}'))
            ->push($this->reply($plan))
            ->push($this->reply('{"approve":true,"feedback":"Fits","recommendations":[]}'))
            ->push($this->reply($plan));
        $master = JsonDocument::fromValue($doc)->at('/root/nodes/0/values/text');
        self::assertIsString($master);
        $tooLong = str_replace('I replaced spreadsheet imports', str_repeat('A long entry. ', 500), $master);
        try {
            app(Runner::class)->run($doc, ['masterYaml' => $tooLong]);
            self::fail('Oversized proof passed');
        } catch (InvalidEdition $error) {
            self::assertStringContainsString('repeated', $error->getMessage());
        }
        Http::assertSentCount(4);
    }

    public function test_cancellation_prevents_a_follow_up_request(): void
    {
        Http::fakeSequence()->push($this->reply('first'));
        $calls = 0;
        try {
            app(Runner::class)->run($this->graph(), checkpoint: static function () use (&$calls): void {
                if (++$calls === 2) {
                    throw new RunCancelled('Cancelled');
                }
            });
            self::fail('Ignored cancellation');
        } catch (RunCancelled $e) {
            self::assertSame('Cancelled', $e->getMessage());
        }
        Http::assertSentCount(1);
    }
}
