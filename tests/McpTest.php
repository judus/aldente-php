<?php

declare(strict_types=1);
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\McpServiceProvider;
use Opis\JsonSchema\Validator;
use Orchestra\Testbench\TestCase;
use Symfony\Component\HttpFoundation\Response;
use Werft\Graph\Catalog\Registry;
use Werft\Laravel\Mcp\Ability;
use Werft\Laravel\Mcp\Tools\CreateWorkflow;
use Werft\Laravel\Mcp\Tools\DeleteWorkflow;
use Werft\Laravel\Mcp\Tools\ListWorkflows;
use Werft\Laravel\Mcp\Tools\TestNode;
use Werft\Laravel\Mcp\WerftServer;
use Werft\Laravel\WerftServiceProvider;

final class DirectToolsServer extends Server
{
    protected array $tools = [ListWorkflows::class, CreateWorkflow::class, DeleteWorkflow::class, TestNode::class];
}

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
        $config->set('werft.mcp_middleware', ['auth:web,agent']);
        $config->set('auth.guards.agent', ['driver' => 'test-agent']);
        $config->set('werft.source_directory', $this->directory);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Auth::viaRequest('test-agent', static fn (Request $request) => $request->bearerToken() === 'test-token' ? new GenericUser(['id' => 2]) : null);
        Storage::fake('local');
        self::assertSame(0, Artisan::call('migrate'));
        Gate::define('werft.editSource', fn (GenericUser $user) => $user->getAuthIdentifier() === 1);
        foreach (Ability::cases() as $ability) {
            Gate::define($ability, fn (GenericUser $user) => $user->getAuthIdentifier() === 1 || $ability === Ability::Read && $user->getAuthIdentifier() === 2);
        }
        $this->asUser(1);
    }

    private function asUser(int $id): void
    {
        $this->actingAs(new GenericUser(['id' => $id, 'remember_token' => null]));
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
        $this->rpc('tools/list')->assertOk()->assertJsonPath('result.tools.*.name', [
            'discover', 'get_documentation', 'query', 'execute', 'run', 'develop_node',
        ]);
        WerftServer::tool(ListWorkflows::class)->assertNotRegistered();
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

    public function test_individual_laravel_tools_share_the_grouped_contract(): void
    {
        $spec = (new ListWorkflows)->toArray();
        if (! isset($spec['inputSchema'], $spec['outputSchema'])) {
            self::fail('ListWorkflows must advertise both schemas.');
        }
        $this->tool('get_documentation', ['topic' => 'tools.list_workflows'])
            ->assertJsonPath('result.structuredContent.inputSchema', $spec['inputSchema'])
            ->assertJsonPath('result.structuredContent.outputSchema', $spec['outputSchema']);

        DirectToolsServer::tool(CreateWorkflow::class, [
            'name' => 'Native',
            'document' => ['format' => 1, 'root' => ['nodes' => [], 'cables' => []], 'definitions' => []],
        ])->assertOk()->assertStructuredContentStructure(['id', 'revision']);
        $grouped = $this->operation('query', 'list_workflows')->assertJsonPath('result.structuredContent.items.0.name', 'Native');
        $items = $grouped->json('result.structuredContent');
        self::assertIsArray($items);
        DirectToolsServer::tool(ListWorkflows::class)->assertOk()->assertExactStructuredContent($items);

        $invalid = ['offset' => -1];
        $failure = $this->operation('query', 'list_workflows', $invalid, 'INVALID_ARGUMENTS');
        DirectToolsServer::tool(ListWorkflows::class, $invalid)->assertHasErrors()
            ->assertStructuredContentPath('error.code', 'INVALID_ARGUMENTS')
            ->assertStructuredContentPath('error.topic', $this->field($failure, 'error.topic'));
    }

    public function test_direct_and_grouped_calls_enforce_each_ability_before_execution(): void
    {
        $delete = new DeleteWorkflow;
        self::assertTrue($delete->eligibleForRegistration());
        Gate::define(Ability::Delete, fn () => false);
        Gate::define(Ability::Run, fn () => false);

        DirectToolsServer::tools()->assertRegistered([ListWorkflows::class, CreateWorkflow::class])
            ->assertNotRegistered([DeleteWorkflow::class, TestNode::class]);
        DirectToolsServer::tool(DeleteWorkflow::class)->assertNotRegistered();
        $this->tool('discover')->assertDontSee('delete_workflow')->assertDontSee('test_node');
        $this->operation('execute', 'delete_workflow', [], 'INVALID_ARGUMENTS');
        $denied = $delete->handle(new McpRequest);
        self::assertSame('FORBIDDEN', data_get($denied->getStructuredContent(), 'error.code'));

        $this->asUser(2);
        DirectToolsServer::tool(CreateWorkflow::class)->assertNotRegistered();
        DirectToolsServer::tool(ListWorkflows::class)->assertOk();
        $this->asUser(3);
        DirectToolsServer::tool(ListWorkflows::class)->assertNotRegistered();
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
        $this->operation('query', 'validate_workflow', compact('id') + ['inputs' => ['message' => 'Ready']])->assertJsonPath('result.structuredContent.interface.inputs.0.name', 'message');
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
        $revision = $this->field($second, 'revision');
        $this->example('delete_workflow', compact('id', 'revision'));
        $examples = json_decode(File::get(__DIR__.'/../resources/mcp/examples.json'), true, 64, JSON_THROW_ON_ERROR);
        self::assertIsArray($examples);
        self::assertEqualsCanonicalizing(array_keys($examples), array_keys($this->called));
    }

    public function test_protocol_and_every_advertised_contract_can_be_looked_up(): void
    {
        $this->rpc('initialize', ['protocolVersion' => '2025-11-25', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']])->assertJsonPath('result.serverInfo.name', 'Werft Studio');
        $index = $this->tool('discover');
        $topics = $index->json('result.structuredContent.topics');
        self::assertIsArray($topics);
        foreach ($topics as $topic) {
            self::assertIsString($topic);
            $this->tool('get_documentation', compact('topic'))->assertJsonPath('result.structuredContent.topic', $topic);
        }
        $this->tool('get_documentation', ['topic' => 'workflows.schema'])->assertJsonPath('result.structuredContent.schema.properties.format.const', 1);
        $groups = $index->json('result.structuredContent.operations');
        self::assertIsArray($groups);
        foreach ($groups as $tool => $operations) {
            self::assertIsString($tool);
            self::assertIsArray($operations);
            foreach (array_keys($operations) as $operation) {
                self::assertIsString($operation);
                $this->tool('get_documentation', ['topic' => 'tools.'.$operation])->assertJsonPath('result.structuredContent.tool', $tool);
                $response = $this->operation($tool, $operation, ['unknownArgument' => true], 'INVALID_ARGUMENTS');
                $response->assertJsonPath('result.structuredContent.error.topic', 'tools.'.$operation);
            }
        }
        Auth::logout();
        $this->rpc('tools/list')->assertUnauthorized();
        $this->withToken('test-token');
        $this->rpc('tools/list')->assertOk()->assertJsonCount(3, 'result.tools');
        $this->operation('query', 'list_workflows')->assertJsonPath('result.structuredContent.total', 0);
    }

    public function test_php_requires_both_permissions_and_workflow_writes_cannot_install_it(): void
    {
        Gate::define('werft.editSource', fn () => false);
        $this->tool('discover')->assertDontSee('read_node_source')->assertDontSee('create_node');
        $this->tool('execute', ['operation' => 'create_node', 'arguments' => ['name' => 'Nope', 'source' => '<?php']], true);
        $this->rpc('tools/call', ['name' => 'develop_node', 'arguments' => ['operation' => 'create_node']])->assertJsonStructure(['error' => ['code']]);
        self::assertDirectoryDoesNotExist($this->directory);
    }

    public function test_mcp_preserves_studio_drafts_and_rejects_stale_updates(): void
    {
        $id = (string) Str::uuid();
        $doc = ['format' => 1, 'root' => ['nodes' => [], 'cables' => []], 'definitions' => []];
        $space = ['active' => $id, 'open' => [$id], 'files' => [['id' => $id, 'modified' => 1, 'name' => 'Sketch', 'favorite' => true, 'saved' => $doc, 'draft' => $doc]], 'releases' => []];
        $revision = $this->putJson('/editor/workspace', $space)->assertOk()->json('revision');
        self::assertIsString($revision);
        $this->operation('execute', 'update_workflow', compact('id', 'revision') + ['document' => $doc], 'INVALID_WORKSPACE')->assertSee('Studio draft');
        $this->operation('query', 'read_workflow', ['id' => $id, 'version' => 'draft'])->assertJsonPath('result.structuredContent.hasDraft', true);
        $this->getJson('/editor/workspace')->assertJsonPath('revision', $revision);
    }

    public function test_diagnostics_identify_endpoints_inputs_and_fields_before_execution(): void
    {
        $node = ['type' => 'length_v1', 'values' => (object) [], 'position' => ['x' => 0, 'y' => 0]];
        $document = ['format' => 1, 'root' => ['nodes' => [['id' => 'a'] + $node, ['id' => 'b'] + $node], 'cables' => []], 'definitions' => []];
        $this->operation('query', 'validate_workflow', ['document' => $document, 'inputs' => (object) []], 'MISSING_INPUT')->assertJsonPath('result.structuredContent.error.context.field', 'text');
        $document['root']['cables'][] = ['from' => ['node' => 'a', 'port' => 'result'], 'to' => ['node' => 'b', 'port' => 'text']];
        $bad = $this->operation('query', 'validate_workflow', compact('document'), 'INCOMPATIBLE_SOCKET_TYPES');
        $bad->assertJsonPath('result.structuredContent.error.context.from', 'a.result')->assertJsonPath('result.structuredContent.error.context.to', 'b.text')->assertJsonPath('result.structuredContent.error.context.actual', 'int')->assertJsonPath('result.structuredContent.error.context.expected', 'string')->assertJsonPath('result.structuredContent.error.retry', 'correct_input');
        unset($document['root']['nodes'][1]['position']);
        $bad = $this->operation('query', 'validate_workflow', compact('document'), 'INVALID_GRAPH');
        self::assertStringContainsString('/root/nodes/1', $this->field($bad, 'error.message'));
        $this->assertDatabaseCount('werft_runs', 0);
    }

    public function test_unexpected_host_failure_reports_a_reference_without_disclosing_details(): void
    {
        app()->bind(Registry::class, fn () => throw new RuntimeException('private diagnostic'));
        $result = $this->operation('query', 'list_node_types', [], 'HOST_ERROR');
        $result->assertDontSee('private diagnostic')->assertJsonPath('result.structuredContent.error.retry', 'stop');
        self::assertTrue(Str::isUuid($this->field($result, 'error.context.reference')));
    }
}
