<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Ai\AiServiceProvider;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Graph\Execution\Runner;
use Maduser\Aldente\Laravel\AldenteServiceProvider;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use Maduser\Aldente\Laravel\Exceptions\DatabaseQueryFailed;
use Maduser\Aldente\Laravel\Exceptions\StudioConfigurationException;
use Maduser\Aldente\Laravel\Nodes\AiRequest;
use Maduser\Aldente\Laravel\Nodes\DatabaseQuery;
use Maduser\Aldente\Laravel\Services\OpenAiResponses;
use Maduser\Aldente\Laravel\Services\SqliteQuery;
use Orchestra\Testbench\TestCase;

final class ServiceNodesTest extends TestCase
{
    private string $path;

    protected function getPackageProviders($app): array
    {
        return [AldenteServiceProvider::class, AiServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->path = sys_get_temp_dir().'/aldente-'.Str::uuid().'.sqlite';
        Config::set('aldente.databases', [
            'scratch' => ['label' => 'Scratch', 'path' => $this->path, 'writable' => true],
            'report' => ['label' => 'Reports', 'path' => $this->path],
        ]);
        Config::set('aldente.ai_services', [
            'first' => ['label' => 'First', 'key' => 'private-one', 'model' => 'first-model'],
            'second' => ['label' => 'Second', 'key' => 'private-two', 'model' => 'second-model'],
        ]);
        Config::push('aldente.nodes', DatabaseQuery::class);
        Config::push('aldente.nodes', AiRequest::class);
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
        parent::tearDown();
    }

    public function test_profiles_stay_private_and_a_workflow_can_query_prompt_and_extract(): void
    {
        $catalog = json_encode(app(Registry::class)->catalog(), JSON_THROW_ON_ERROR);
        self::assertStringContainsString('Reports', $catalog);
        self::assertStringContainsString('Second', $catalog);
        self::assertStringNotContainsString($this->path, $catalog);
        self::assertStringNotContainsString('private-', $catalog);
        self::assertStringNotContainsString('second-model', $catalog);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'status' => 'completed',
            'usage' => ['total_tokens' => 42],
            'output' => [['type' => 'reasoning'], ['type' => 'message', 'content' => [
                ['type' => 'output_text', 'text' => '{"answer":'],
                ['type' => 'output_text', 'text' => '"Hello Ada"}'],
            ]]],
        ])]);
        $doc = json_decode(<<<'JSON'
        {
          "format":1,"definitions":[],
          "root":{"nodes":[
            {"id":"db","position":{"x":0,"y":0},"type":"database_query_v1","values":{"sql":"SELECT :name AS name","bindings":"{\"name\":\"Ada\"}"}},
            {"id":"encode","position":{"x":0,"y":0},"type":"json_encode_v1","values":{}},
            {"id":"ai","position":{"x":0,"y":0},"type":"ai_request_v1","values":{"service":"second","instructions":"Return JSON","maxTokens":256}},
            {"id":"decode","position":{"x":0,"y":0},"type":"json_decode_v1","values":{}},
            {"id":"extract","position":{"x":0,"y":0},"type":"json_extract_v1","values":{"pointer":"/answer"}}
          ],"cables":[
            {"from":{"node":"db","port":"rows"},"to":{"node":"encode","port":"value"}},
            {"from":{"node":"encode","port":"json"},"to":{"node":"ai","port":"prompt"}},
            {"from":{"node":"ai","port":"text"},"to":{"node":"decode","port":"json"}},
            {"from":{"node":"decode","port":"document"},"to":{"node":"extract","port":"document"}}
          ]},
          "interface":{"inputs":[],"parameters":[],"outputs":[
            {"id":"answer","target":{"node":"extract","port":"text"}},
            {"id":"usage","target":{"node":"ai","port":"tokens"}}
          ]}
        }
        JSON, false, 64, JSON_THROW_ON_ERROR);
        self::assertSame(['Hello Ada', 42], array_column(app(Runner::class)->run($doc), 'value'));
        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $r): bool => $r->hasHeader('Authorization', 'Bearer private-two')
            && $r['model'] === 'second-model' && $r['input'] === [
                ['role' => 'system', 'content' => 'Return JSON'],
                ['role' => 'user', 'content' => [['type' => 'input_text', 'text' => '[{"name":"Ada"}]']]],
            ]
            && $r['max_output_tokens'] === 256 && $r['store'] === false);
    }

    public function test_sql_writes_once_and_rejects_unsafe_or_ambiguous_statements(): void
    {
        $db = new SqliteQuery;
        $db->execute('scratch', 'create table people(name text, number real, active integer, note text)', '[]');
        $insert = $db->execute('scratch', 'insert into people values(?,?,?,?)', '["O\'Reilly",2.5,true,null]');
        self::assertSame(1, $insert['changes']);
        self::assertSame(0, $insert['count']);
        foreach ([
            ['report', 'drop table people', '[]'],
            ['scratch', 'delete from people; select 1', '[]'],
            ['scratch', 'delete from people returning name', '[]'],
            ['scratch', "attach database ':memory:' as other", '[]'],
            ['scratch', 'pragma database_list', '[]'],
            ['scratch', 'select :missing', '{"other":9}'],
            ['scratch', 'select ?', '[[]]'],
            ['scratch', 'select 1 as n, 2 as n', '[]'],
            ['scratch', "select x'00'", '[]'],
            ['scratch', "select cast(x'ff' as text)", '[]'],
            ['scratch', 'select zeroblob(4)', '[]'],
            ['scratch', 'select hex(zeroblob(524288)) as too_large', '[]'],
            ['scratch', 'with recursive r(x) as (values (1) union all select x+1 from r where x<1001) select x from r', '[]'],
        ] as [$connection,$sql,$bindings]) {
            try {
                $db->execute($connection, $sql, $bindings);
                self::fail("Unexpected success for $sql");
            } catch (DatabaseQueryFailed $e) {
                self::assertStringNotContainsString($this->path, $e->getMessage());
            }
        }
        $result = $db->execute('report', 'select * from people;', '[]');
        self::assertSame(1, $result['count']);
        self::assertSame('[{"name":"O\'Reilly","number":2.5,"active":1,"note":null}]', $result['rows']->encode());
        $this->expectException(StudioConfigurationException::class);
        $db->execute('report.path', 'select 1', '[]');
    }

    public function test_provider_details_do_not_escape_on_error(): void
    {
        Http::fakeSequence()->push('private-two', 401)->push(['status' => 'incomplete'])->push(['status' => 'completed', 'usage' => ['total_tokens' => 5], 'output' => []]);
        $client = app(OpenAiResponses::class);
        foreach (['401', 'complete', 'no text'] as $expected) {
            try {
                $client->request('second', '', 'Hi', 32);
                self::fail('Invalid response accepted');
            } catch (AiRequestFailed $e) {
                self::assertStringContainsString($expected, $e->getMessage());
                self::assertStringNotContainsString('private-two', $e->getMessage());
            }
        }
        Config::set('aldente.ai_services.first.key', null);
        $this->expectException(AiRequestFailed::class);
        $client->request('first', '', 'Hi', 32);
    }
}
