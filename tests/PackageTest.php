<?php

declare(strict_types=1);
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Orchestra\Testbench\TestCase;
use Werft\Graph;
use Werft\Laravel\WerftServiceProvider;

final class Greeting implements Graph\NodeInterface
{
    public function __construct(private DateTimeImmutable $time) {}

    public static function getSchema(): Graph\NodeSchema
    {
        return Graph\NodeSchema::create('greeting', 'Greet', 'Host', controls: [new Graph\UI\TextInput('name', 'world')], outputs: [new Graph\Output('result', 'string')]);
    }

    public function execute(Graph\ExecutionContextInterface $context): array
    {
        return ['result' => $this->time->format('Y').': '.$context->getString('name')];
    }
}
final class PackageTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [WerftServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('werft.prefix', 'internal/flows');
        $app['config']->set('werft.nodes', [Greeting::class]);
        $app->instance(DateTimeImmutable::class, new DateTimeImmutable('2026-01-01'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate')->assertSuccessful();
    }

    private function asUser(int $id): void
    {
        $this->actingAs(new GenericUser(['id' => $id]));
    }

    private function graph(): array
    {
        return ['format' => 1, 'definitions' => [], 'root' => ['nodes' => [['type' => 'greeting_v1', 'id' => 'a', 'position' => ['x' => 0, 'y' => 0], 'values' => (object) ['name' => '  Werft  ']]], 'cables' => []]];
    }

    private function space(): array
    {
        $id = (string) Str::uuid();

        return ['files' => [['id' => $id, 'draft' => null, 'saved' => $this->graph(), 'name' => 'Orders', 'modified' => 123, 'favorite' => false]], 'releases' => [], 'open' => [$id], 'active' => $id];
    }

    public function test_custom_host_catalog_and_dependency_injection(): void
    {
        $this->getJson('/internal/flows/catalog')->assertUnauthorized();
        $this->postJson('/internal/flows/runs', $this->graph())->assertUnauthorized();
        $this->asUser(1);
        $this->getJson('/internal/flows/catalog')->assertOk()->assertJsonPath('greeting_v1.controls.0.key', 'name')->assertJsonMissingPath('text_v1');
        $this->postJson('/internal/flows/runs', $this->graph())->assertOk()->assertJsonPath('0.value', '2026:   Werft  ');
        $this->postJson('/internal/flows/runs', ['format' => 1])->assertStatus(422);
        $this->getJson('/werft/catalog')->assertNotFound();
    }

    public function test_artisan_node_runs_with_a_handwritten_node_after_registration(): void
    {
        $this->asUser(1);
        $root = sys_get_temp_dir().'/werft-generator-'.Str::uuid();
        $namespace = $this->app->getNamespace();
        $this->app->useAppPath($root);
        try {
            $this->artisan('make:werft-node', ['name' => 'Messages/RelayMessage'])->assertSuccessful();
            $class = $namespace.'Werft\\Nodes\\Messages\\RelayMessage';
            require $root.'/Werft/Nodes/Messages/RelayMessage.php';
            self::assertNull((new Graph\Catalog\Registry(config('werft.nodes')))->get('relay_message_v1'));
            config(['werft.nodes' => [Greeting::class, $class]]);
            $this->getJson('/internal/flows/catalog')->assertOk()
                ->assertJsonPath('relay_message_v1.title', 'Relay Message')
                ->assertJsonPath('relay_message_v1.category', 'Custom');
            $doc = $this->graph();
            $doc['root']['nodes'][] = ['type' => 'relay_message_v1', 'id' => 'b', 'position' => ['x' => 300, 'y' => 0], 'values' => (object) []];
            $doc['root']['cables'][] = ['from' => ['node' => 'a', 'port' => 'result'], 'to' => ['node' => 'b', 'port' => 'text']];
            $this->postJson('/internal/flows/runs', $doc)->assertOk()->assertJsonCount(1)
                ->assertJsonPath('0.id', 'b/result')->assertJsonPath('0.value', '2026:   Werft  ');
            $doc['root']['cables'] = [];
            $this->postJson('/internal/flows/runs', $doc)->assertOk()->assertJsonPath('1.value', 'Hello Werft');
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_workspace_is_private_atomic_and_conflict_checked(): void
    {
        $path = '/internal/flows/workspace';
        $data = $this->space();
        $this->putJson($path, $data)->assertUnauthorized();
        $this->asUser(1);
        $revision = $this->putJson($path, $data)->assertOk()->json('revision');
        $this->putJson($path, $data)->assertConflict();
        $this->asUser(2);
        $this->getJson($path)->assertExactJson(['revision' => null, 'workspace' => null]);
        $this->putJson($path, $data, ['X-Werft-Revision' => $revision])->assertConflict();
        $this->asUser(1);
        $headers = ['X-Werft-Revision' => $revision];
        $bad = $data;
        $bad['files'][0]['saved']['root']['nodes'][0]['type'] = 'unregistered_v1';
        $this->putJson($path, $bad, $headers)->assertStatus(422);
        $this->getJson($path)->assertJsonPath('revision', $revision)->assertJsonPath('workspace.files.0.saved.root.nodes.0.values.name', '  Werft  ');
        $this->putJson($path, $data, $headers)->assertOk();
        $this->putJson($path, $data, $headers)->assertConflict();
    }

    public function test_library_is_append_only(): void
    {
        $this->asUser(1);
        $space = $this->space();
        $def = ['id' => (string) Str::uuid(), 'name' => 'Greeting', 'publication' => ['family' => (string) Str::uuid(), 'version' => 1], 'graph' => $this->graph()['root'], 'inputs' => [], 'outputs' => [], 'parameters' => []];
        $space['releases'][] = ['entry' => $def['id'], 'published' => 10, 'category' => 'Custom', 'description' => '', 'source' => ['file' => $space['active'], 'type' => 'a'], 'bundle' => ['format' => 1, 'root' => ['nodes' => [], 'cables' => []], 'definitions' => [$def]]];
        $path = '/internal/flows/workspace';
        $headers = ['X-Werft-Revision' => $this->putJson($path, $space)->assertOk()->json('revision')];
        $space['releases'][0]['description'] = 'changed';
        $this->putJson($path, $space, $headers)->assertStatus(422);
        $space['releases'] = [];
        $this->putJson($path, $space, $headers)->assertStatus(422);
    }
}
