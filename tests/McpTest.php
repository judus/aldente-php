<?php

declare(strict_types=1);
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Server\McpServiceProvider;
use Opis\JsonSchema\Validator;
use Orchestra\Testbench\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Werft\Laravel\WerftServiceProvider;

final class McpTest extends TestCase
{
    private string $directory;

    protected function getPackageProviders($app): array
    {
        return [McpServiceProvider::class, WerftServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->directory = sys_get_temp_dir().'/werft-mcp-'.Str::uuid();
        $config = $app->make(Repository::class);
        $config->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $config->set('database.default', 'testing');
        $config->set('werft.prefix', 'editor');
        $config->set('werft.mcp_middleware', ['auth']);
        $config->set('werft.source_directory', $this->directory);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        self::assertSame(0, Artisan::call('migrate'));
        foreach (['mcp', 'mcpWrite', 'mcpRun', 'mcpSource', 'mcpDelete', 'editSource'] as $ability) {
            Gate::define('werft.'.$ability, fn (GenericUser $user) => $user->getAuthIdentifier() === 1 || $ability === 'mcp' && $user->getAuthIdentifier() === 2);
        }
        $this->asUser(1);
    }

    private function asUser(int $id): void
    {
        $this->actingAs(new GenericUser(['id' => $id]));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            File::deleteDirectory($this->directory);
        }
        parent::tearDown();
    }

    /** @param array<string,mixed> $params
     * @return TestResponse<Response> */
    private function rpc(string $method, array $params = []): TestResponse
    {
        app()->forgetScopedInstances();

        return $this->postJson('/editor/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params]);
    }

    /** @param array<string,mixed> $arguments
     * @return TestResponse<Response> */
    private function tool(string $name, array $arguments = [], bool $failure = false): TestResponse
    {
        $response = $this->rpc('tools/call', ['name' => $name, 'arguments' => (object) $arguments])->assertOk();
        self::assertSame($failure, $response->json('result.isError'), (string) $response->getContent());

        return $response;
    }

    /** @param array<string,mixed> $args
     * @return TestResponse<Response> */
    private function operation(string $tool, string $operation, array $args = [], ?string $error = null): TestResponse
    {
        $response = $this->tool($tool, ['operation' => $operation, 'arguments' => (object) $args], $error !== null);
        if ($error !== null) {
            $response->assertJsonPath('result.structuredContent.error.code', $error);
            self::assertStringContainsString('get_documentation', (string) $response->getContent());
        }

        return $response;
    }

    public function test_discovery_and_access(): void
    {
        $this->rpc('tools/list')->assertOk()->assertJsonCount(6, 'result.tools');
        $this->tool('discover')->assertJsonStructure(['result' => ['structuredContent' => ['topics', 'operations' => ['develop_node' => ['create_node']]]]]);
        $this->tool('get_documentation')->assertJsonPath('result.structuredContent.topic', 'overview');
        $this->operation('query', 'list_workflows')->assertJsonPath('result.structuredContent.total', 0);
        $this->operation('query', 'read_workflow', ['id' => 'x'], 'INVALID_ARGUMENTS');
        $this->asUser(2);
        $this->rpc('tools/list')->assertJsonCount(3, 'result.tools');
        $this->tool('discover')->assertDontSee('create_node')->assertDontSee('read_node_source');
        $this->tool('get_documentation', ['topic' => 'tools.create_node'], true)->assertJsonPath('result.structuredContent.error.code', 'UNKNOWN_TOPIC');
        $this->asUser(3);
        $this->rpc('tools/list')->assertForbidden();
    }

    /** @var array<string,true> */
    private array $called = [];

    /** @param TestResponse<Response> $response */
    private function field(TestResponse $response, string $key): string
    {
        $value = $response->json('result.structuredContent.'.$key);
        self::assertIsString($value);

        return $value;
    }

    /** @param array<string,mixed> $replace
     * @return TestResponse<Response> */
    private function example(string $name, array $replace = []): TestResponse
    {
        $doc = $this->tool('get_documentation', ['topic' => 'tools.'.$name]);
        $tool = $this->field($doc, 'tool');
        $args = $doc->json('result.structuredContent.example.arguments');
        self::assertIsArray($args);
        $params = $replace;
        foreach ($args as $key => $value) {
            self::assertIsString($key);
            if (! array_key_exists($key, $params)) {
                $params[$key] = $value;
            }
        }
        $response = $this->operation($tool, $name, $params);
        $body = json_decode((string) $response->getContent(), false, 128, JSON_THROW_ON_ERROR);
        $result = data_get($body, 'result.structuredContent');
        $schema = $doc->json('result.structuredContent.outputSchema');
        $check = (new Validator)->validate($result, json_encode($schema, JSON_THROW_ON_ERROR));
        self::assertTrue($check->isValid(), $name.' '.json_encode($result));
        $this->called[$name] = true;

        return $response;
    }

    public function test_the_documented_calls_execute_end_to_end(): void
    {
        $this->example('list_node_types');
        $this->example('describe_node');
        $this->example('get_node_template')->assertSee('GreetingCard');
        $this->operation('develop_node', 'validate_node_source', ['name' => 'Invalid', 'source' => '<?php class {'], 'INVALID_SOURCE')->assertSee('Line 1');
        $this->example('validate_node_source')->assertJsonPath('result.structuredContent.type', 'greeting_card_v1');
        self::assertDirectoryDoesNotExist($this->directory);
        $created = $this->example('create_node');
        $hash = $this->field($created, 'revision');
        $read = $this->example('read_node_source');
        $read->assertJsonPath('result.structuredContent.revision', $hash);
        $this->operation('develop_node', 'create_node', ['name' => 'GreetingCard', 'source' => $this->field($read, 'source')], 'SOURCE_CONFLICT');
        $job = $this->field($this->example('test_node'), 'run');
        $this->operation('develop_node', 'delete_node', ['name' => 'GreetingCard', 'revision' => $hash], 'NODE_IN_USE');
        self::assertSame(0, Artisan::call('werft:work', ['--once' => true]));
        $this->example('inspect_run', ['id' => $job])->assertJsonPath('result.structuredContent.run.outputs.0.value', 'Hello Werft');
        $changed = $this->field($this->example('update_node', ['revision' => $hash]), 'revision');
        self::assertNotSame($hash, $changed);
        $this->operation('develop_node', 'update_node', ['revision' => $hash, 'name' => 'GreetingCard', 'source' => $this->field($read, 'source')], 'SOURCE_CONFLICT');
        $this->example('delete_node', ['revision' => $changed]);
        self::assertFileDoesNotExist($this->directory.'/GreetingCard.php');

        $this->example('list_workflows');
        $this->example('validate_workflow');
        $first = $this->example('create_workflow');
        $id = $this->field($first, 'id');
        $revision = $this->field($first, 'revision');
        $this->example('read_workflow', compact('id'));
        $edited = $this->example('update_workflow', compact('id', 'revision'));
        $this->operation('execute', 'delete_workflow', compact('id', 'revision'), 'STALE_WORKSPACE');
        $revision = $this->field($edited, 'revision');
        $release = $this->example('publish_composition', compact('id', 'revision'));
        $this->example('read_composition', ['entry' => $this->field($release, 'entry')]);
        $revision = $this->field($release, 'revision');
        $family = $this->field($release, 'family');
        $next = $this->example('publish_composition', compact('id', 'revision', 'family'));
        $next->assertJsonPath('result.structuredContent.version', 2);
        $this->example('list_compositions')->assertJsonPath('result.structuredContent.total', 2);
        $this->example('find_node_usages')->assertJsonPath('result.structuredContent.total', 3);
        $revision = $this->field($next, 'revision');
        $queue = $this->example('run_workflow', compact('id', 'revision') + ['copies' => 2]);
        $run = $this->field($queue, 'runs.0');
        $this->example('control_run', ['id' => $this->field($queue, 'runs.1')])->assertJsonPath('result.structuredContent.run.status', 'cancelled');
        self::assertSame(0, Artisan::call('werft:work', ['--once' => true]));
        $this->example('list_runs');
        $this->example('inspect_run', ['id' => $run])->assertJsonPath('result.structuredContent.run.status', 'completed');
        $result = $this->field($this->example('list_results', compact('run')), 'items.0.id');
        $this->example('read_result', ['id' => $result])->assertJsonPath('result.structuredContent.base64', base64_encode('Hello from MCP'));
        $this->example('read_result', ['id' => $result, 'kind' => 'workflow']);
        $this->asUser(2);
        $this->operation('query', 'inspect_run', ['id' => $run], 'NOT_FOUND');
        $this->operation('query', 'read_result', ['id' => $result], 'NOT_FOUND');
        $this->operation('query', 'read_workflow', compact('id'), 'NOT_FOUND');
        $this->asUser(1);
        $second = $this->example('create_workflow', ['name' => 'Another', 'revision' => $revision]);
        $revision = $this->field($second,'revision');
        $this->example('delete_workflow',compact('id','revision'));
        $examples = json_decode(File::get(__DIR__.'/../resources/mcp/examples.json'),true,64,JSON_THROW_ON_ERROR);
        self::assertIsArray($examples);
        self::assertEqualsCanonicalizing(array_keys($examples),array_keys($this->called));
    }
}
