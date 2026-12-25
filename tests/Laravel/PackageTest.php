<?php

declare(strict_types=1);
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Maduser\Aldente\Graph;
use Maduser\Aldente\Laravel\AldenteServiceProvider;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;
use Maduser\Aldente\Laravel\Exceptions\StudioConfigurationException;
use Maduser\Aldente\Laravel\Exceptions\WorkspaceStorageException;
use Maduser\Aldente\Laravel\Execution\Run;
use Maduser\Aldente\Laravel\Nodes\PreviewPdf;
use Maduser\Aldente\Laravel\Nodes\SavePdf;
use Maduser\Aldente\Laravel\Nodes\SaveText;
use Maduser\Aldente\Laravel\Source\SourceStore;
use Maduser\Aldente\UI;
use Orchestra\Testbench\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class Greeting implements Graph\NodeInterface
{
    public function __construct(private DateTimeImmutable $time) {}

    public static function getSchema(): Graph\NodeSchema
    {
        return Graph\NodeSchema::create('greeting', 'Greet', 'Host', controls: [new UI\TextInput('name', 'world')], outputs: [new Graph\Output('result', 'string')]);
    }

    public function execute(Graph\ExecutionContextInterface $context): array
    {
        return ['result' => $this->time->format('Y').': '.$context->getString('name')];
    }
}

final class BadGreeting implements Graph\NodeInterface
{
    public static function getSchema(): Graph\NodeSchema
    {
        return Greeting::getSchema();
    }

    public function execute(Graph\ExecutionContextInterface $context): array
    {
        return ['result' => 42];
    }
}

final class FailingSelection implements Graph\NodeInterface
{
    public function __construct(private Throwable $failure) {}

    public static function getSchema(): Graph\NodeSchema
    {
        return Greeting::getSchema();
    }

    public function execute(Graph\ExecutionContextInterface $context): array
    {
        throw $this->failure;
    }
}

final class PdfFixture implements Graph\NodeInterface
{
    public const string BYTES = "%PDF-1.7\n\xff\x00private\n%%EOF\n";

    public static function getSchema(): Graph\NodeSchema
    {
        return Graph\NodeSchema::create('pdf_fixture', outputs: [Graph\PdfDocument::output()]);
    }

    public function execute(Graph\ExecutionContextInterface $context): array
    {
        return ['pdf' => new Graph\PdfDocument(self::BYTES)];
    }
}

final class PackageTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [AldenteServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $config = $app->make(Repository::class);
        $config->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        $config->set('database.default', 'testing');
        $config->set('database.connections.testing.foreign_key_constraints', true);
        $config->set('aldente.prefix', 'internal/flows');
        $config->set('aldente.nodes', [Greeting::class]);
        $app->instance(DateTimeImmutable::class, new DateTimeImmutable('2026-01-01'));
    }

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(0, Artisan::call('migrate'));
    }

    public function test_studio_installs_to_the_host_and_rejects_invalid_replacements(): void
    {
        $base = base_path();
        $dir = sys_get_temp_dir().'/aldente-studio-'.Str::uuid();
        $source = $dir.'/node_modules/@maduser/aldente-app/packages/studio/dist';
        $app = app();
        try {
            $app->setBasePath($dir);
            File::ensureDirectoryExists($source.'/assets');
            File::ensureDirectoryExists($source.'/.vite');
            File::copy(__DIR__.'/../../studio.lock.json', $source.'/release.json');
            File::put($source.'/.vite/manifest.json', '{"index.html":{"file":"assets/index.js","css":["assets/style.css"]}}');
            File::put($source.'/assets/index.js', 'first');
            File::put($source.'/assets/style.css', 'body{}');
            Artisan::call('aldente:studio');
            self::assertSame('first', File::get($dir.'/resources/studio/assets/index.js'));
            File::put($source.'/assets/index.js', 'second');
            self::assertSame(0, Artisan::call('aldente:studio'));
            File::delete($source.'/assets/style.css');
            $this->expectException(StudioConfigurationException::class);
            $this->expectExceptionMessage('Missing Studio asset');
            Artisan::call('aldente:studio');
        } finally {
            $app->setBasePath($base);
            try {
                self::assertSame('second', File::get($dir.'/resources/studio/assets/index.js'));
                self::assertFileExists($dir.'/resources/studio/assets/style.css');
            } finally {
                File::deleteDirectory($dir);
            }
        }
    }

    private function asUser(int $id): void
    {
        $this->actingAs(new GenericUser(['id' => $id]));
    }

    /** @return array{format:int,definitions:list<array<string,mixed>>,root:array{nodes:list<array<string,mixed>>,cables:list<array<string,mixed>>}} */
    private function graph(string $type = 'greeting_v1'): array
    {
        return ['format' => 1, 'definitions' => [], 'root' => ['nodes' => [['type' => $type, 'id' => 'a', 'position' => ['x' => 0, 'y' => 0], 'values' => (object) ['name' => '  AlDente  ']]], 'cables' => []]];
    }

    /** @return array{files:list<array<string,mixed>>,releases:list<array<string,mixed>>,open:list<string>,active:string} */
    private function space(): array
    {
        $id = (string) Str::uuid();

        return ['files' => [['id' => $id, 'draft' => null, 'saved' => $this->graph(), 'name' => 'Orders', 'modified' => 123, 'favorite' => false]], 'releases' => [], 'open' => [$id], 'active' => $id];
    }

    /** @param array<string,mixed> $doc
     * @return TestResponse<Response>
     */
    private function execute(array $doc, string $source = 'a'): TestResponse
    {
        $doc['interface'] = ['inputs' => [], 'parameters' => [], 'outputs' => [['id' => 'answer', 'target' => ['node' => $source, 'port' => 'result']]]];
        $url = '/internal/flows/runs';
        $id = $this->postJson($url, ['workflow' => (string) Str::uuid(), 'name' => 'Test', 'document' => $doc])->assertStatus(202)->json('id');
        if (! is_string($id)) {
            self::fail('Missing run id');
        }
        Artisan::call('aldente:worker', ['--once' => true]);

        return $this->getJson("$url/$id")->assertOk();
    }

    public function test_mcp_is_unmounted_without_host_opt_in(): void
    {
        $this->asUser(1);
        $this->postJson('/internal/flows/mcp', [])->assertNotFound();
    }

    public function test_remote_key_is_scoped_and_inputs_are_checked_before_queuing(): void
    {
        $this->asUser(1);
        $data = $this->space();
        $workflow = $data['active'];
        $graph = $this->graph();
        $graph['interface'] = ['inputs' => [], 'parameters' => [['id' => 'who', 'target' => ['node' => 'a', 'port' => 'name']]], 'outputs' => [['id' => 'greeting', 'target' => ['node' => 'a', 'port' => 'result']]]];
        $data['files'][0]['saved'] = $graph;
        $base = '/internal/flows';
        $this->putJson("$base/workspace", $data)->assertOk();
        $path = "$base/api/workflows/$workflow";
        $this->getJson("$path/schema")->assertUnauthorized();
        $key = "$base/workflows/$workflow/key";
        $this->postJson($key)->assertForbidden();
        Gate::define('aldente.issueKey', fn () => true);
        $token = $this->postJson($key)->assertCreated()->json('token');
        if (! is_string($token)) {
            self::fail('Missing token');
        }
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->getJson("$path/schema", $headers)->assertOk()->assertJsonPath('inputs.0.name', 'who');
        $this->getJson("$base/api/workflows/".Str::uuid().'/schema', $headers)->assertNotFound();
        $this->postJson("$path/runs", ['inputs' => ['bad' => 1]], $headers)->assertUnprocessable();
        $this->assertDatabaseCount('aldente_runs', 0);
        $id = $this->postJson("$path/runs", ['inputs' => ['who' => 'Ada']], $headers)->assertStatus(202)->json('id');
        if (! is_string($id)) {
            self::fail('Missing id');
        }
        Artisan::call('aldente:worker', ['--once' => true]);
        $this->getJson("$base/api/runs/$id", $headers)->assertJsonPath('status', 'completed')->assertJsonPath('outputs.0.value', '2026: Ada');
        $this->asUser(2);
        $this->getJson("$base/runs/$id")->assertNotFound();
        $this->asUser(1);
        $this->deleteJson($key)->assertOk();
        $this->getJson("$base/api/runs/$id", $headers)->assertUnauthorized();
    }

    public function test_custom_host_catalog_and_dependency_injection(): void
    {
        $this->getJson('/internal/flows/catalog')->assertUnauthorized();
        $this->postJson('/internal/flows/runs', $this->graph())->assertUnauthorized();
        $this->asUser(1);
        $this->getJson('/internal/flows/catalog')->assertOk()->assertHeader('X-Aldente-Api', '1')->assertJsonPath('greeting_v1.controls.0.key', 'name')->assertJsonMissingPath('text_v1');
        $this->execute($this->graph())->assertJsonPath('outputs.0.value', '2026:   AlDente  ');
        $this->postJson('/internal/flows/runs', ['format' => 1])->assertStatus(422);
        $this->getJson('/aldente/catalog')->assertNotFound();
    }

    public function test_missing_connection_identifies_the_input_in_studio(): void
    {
        config(['aldente.nodes' => [Graph\Nodes\Text\ChangeCase::class]]);
        $this->asUser(1);
        $doc = $this->graph('case_v1');
        $doc['root']['nodes'][0]['values'] = (object) [];
        $this->postJson('/internal/flows/runs', ['document' => $doc, 'name' => 'Test', 'workflow' => (string) Str::uuid()])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Connect a / text before running.');
    }

    public function test_capture_is_opt_in_owner_only_encrypted_and_temporary(): void
    {
        $this->asUser(1);
        $url = '/internal/flows/runs';
        $body = ['workflow' => (string) Str::uuid(), 'name' => 'Inspect', 'document' => $this->graph()];
        $this->postJson($url, $body + ['capture' => 'true'])->assertUnprocessable();
        foreach ([false, true] as $capture) {
            $id = $this->postJson($url, $body + ['capture' => $capture])->assertStatus(202)->json('id');
            if (! is_string($id)) {
                self::fail('Missing run ID');
            }
            Artisan::call('aldente:worker', ['--once' => true]);
            $detail = $this->getJson("$url/$id")->assertOk();
            if (! $capture) {
                $detail->assertJsonPath('capture', null);

                continue;
            }
            $detail->assertJsonPath('capture.entries.0.state', 'executed')->assertJsonPath('capture.entries.0.outputs.result', '2026:   AlDente  ');
            $raw = cache()->get('aldente.inspection.'.$id);
            self::assertIsString($raw);
            self::assertStringNotContainsString('AlDente', $raw);
            $this->asUser(2);
            $this->getJson("$url/$id")->assertNotFound();
            $this->asUser(1);
            $this->travel(16)->minutes();
            $this->getJson("$url/$id")->assertJsonPath('capture', null);
        }
    }

    public function test_invalid_node_output_reaches_the_host_exception_handler(): void
    {
        config(['aldente.nodes' => [BadGreeting::class]]);
        $this->asUser(1);
        $this->execute($this->graph())->assertJsonPath('status', 'failed')->assertJsonPath('outputs', []);
    }

    public function test_artisan_node_runs_with_a_handwritten_node_after_registration(): void
    {
        $this->asUser(1);
        $root = sys_get_temp_dir().'/aldente-generator-'.Str::uuid();
        self::assertNotNull($this->app);
        $namespace = $this->app->getNamespace();
        $this->app->useAppPath($root);
        try {
            self::assertSame(0, Artisan::call('aldente:make-node', ['name' => 'Messages/RelayMessage']));
            $class = $namespace.'Aldente\\Nodes\\Messages\\RelayMessage';
            require $root.'/Aldente/Nodes/Messages/RelayMessage.php';
            self::assertNull($this->app->make(SourceStore::class)->registry()->get('relay_message_v1'));
            config(['aldente.nodes' => [Greeting::class, $class]]);
            $this->getJson('/internal/flows/catalog')->assertOk()->assertHeader('X-Aldente-Api', '1')
                ->assertJsonPath('relay_message_v1.title', 'Relay Message')
                ->assertJsonPath('relay_message_v1.category', 'Custom');
            $doc = $this->graph();
            $doc['root']['nodes'][] = ['type' => 'relay_message_v1', 'id' => 'b', 'position' => ['x' => 300, 'y' => 0], 'values' => (object) []];
            $doc['root']['cables'][] = ['from' => ['node' => 'a', 'port' => 'result'], 'to' => ['node' => 'b', 'port' => 'text']];
            $this->execute($doc, 'b')->assertJsonCount(1, 'outputs')->assertJsonPath('outputs.0.id', 'answer')->assertJsonPath('outputs.0.value', '2026:   AlDente  ');
            $doc['root']['cables'] = [];
            $this->execute($doc, 'b')->assertJsonPath('outputs.0.value', 'Hello AlDente');
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_queue_exposes_actionable_cv_errors_and_keeps_unexpected_exceptions_private(): void
    {
        $this->asUser(1);
        config(['aldente.nodes' => [FailingSelection::class]]);
        foreach ([
            'Check the project IDs.' => new AiRequestFailed('Check the project IDs.'),
            'Select one variant.' => new InvalidEdition('Select one variant.'),
            'Execution failed. Check the worker log.' => new RuntimeException('Private provider response'),
        ] as $message => $error) {
            app()->instance(Throwable::class, $error);
            $this->execute($this->graph())->assertJsonPath('status', 'failed')->assertJsonPath('error', $message);
        }
    }

    public function test_cancelled_storage_is_never_executed_and_preview_is_private(): void
    {
        $this->asUser(1);
        $disk = Storage::fake('local');
        config(['aldente.nodes' => [Graph\Nodes\Values\Text::class, Graph\Nodes\Text\PreviewText::class, SaveText::class]]);
        $doc = $this->graph('text_v1');
        $doc['root']['nodes'][0]['values'] = (object) ['text' => 'note'];
        foreach (['b' => 'preview_text_v1', 'c' => 'save_text_v1'] as $id => $type) {
            $doc['root']['nodes'][] = ['id' => $id, 'type' => $type, 'position' => ['x' => 0, 'y' => 0], 'values' => new stdClass];
            $doc['root']['cables'][] = ['from' => ['node' => 'a', 'port' => 'result'], 'to' => ['node' => $id, 'port' => 'text']];
        }
        $url = '/internal/flows/runs';
        $id = $this->postJson($url, ['workflow' => (string) Str::uuid(), 'name' => 'Write', 'document' => $doc, 'copies' => 2])->assertStatus(202)->json('id');
        if (! is_string($id)) {
            self::fail('Expected run ID');
        }
        $this->postJson("$url/$id/cancel")->assertJsonPath('status', 'cancelled');
        $this->postJson("$url/$id/resume")->assertConflict();
        Artisan::call('aldente:worker', ['--once' => true]);
        Artisan::call('aldente:worker', ['--once' => true]);
        $files = $disk->allFiles('aldente/results');
        self::assertCount(1, $files);
        self::assertSame('note', $disk->get($files[0]));
        $run = Run::query()->where('status', 'completed')->firstOrFail();
        self::assertCount(1, $run->detail(true)['outputs']);
        self::assertSame([], $run->detail(false)['outputs']);
        self::assertNull($run->snapshot);
        self::assertNull($run->inspection);
    }

    public function test_inspection_types_are_private_and_separate_from_presented_values(): void
    {
        $this->asUser(1);
        $id = $this->postJson('/internal/flows/runs', [
            'workflow' => (string) Str::uuid(), 'name' => 'Review', 'document' => $this->graph(),
        ])->assertAccepted()->json('id');
        $run = Run::query()->where('uuid', $id)->firstOrFail();
        $run->inspection = json_encode([
            'values' => ['outputs' => ['pdf' => 'PDF · 42 bytes']],
            'types' => ['outputs' => ['pdf' => Graph\PdfDocument::class]],
        ], JSON_THROW_ON_ERROR);
        $run->status = 'paused';
        $run->save();
        self::assertIsString($id);
        $this->getJson("/internal/flows/runs/$id")
            ->assertJsonPath('inspection.outputs.pdf', 'PDF · 42 bytes')
            ->assertJsonPath('inspectionTypes.outputs.pdf', Graph\PdfDocument::class);
        self::assertNull($run->detail(false)['inspection']);
        self::assertNull($run->detail(false)['inspectionTypes']);
    }

    public function test_pdf_preview_is_private_encrypted_and_expires_with_its_run(): void
    {
        $this->asUser(1);
        $disk = Storage::fake('local');
        config(['aldente.nodes' => [PdfFixture::class, PreviewPdf::class, SavePdf::class]]);
        $doc = $this->graph('pdf_fixture_v1');
        $doc['root']['nodes'][0]['values'] = new stdClass;
        $doc['root']['nodes'][] = ['id' => 'b', 'type' => 'preview_pdf_v1', 'position' => ['x' => 0, 'y' => 0], 'values' => (object) ['pause' => false]];
        $doc['root']['cables'][] = ['from' => ['node' => 'a', 'port' => 'pdf'], 'to' => ['node' => 'b', 'port' => 'document']];
        $url = '/internal/flows/runs';
        $request = ['workflow' => (string) Str::uuid(), 'name' => 'Review', 'document' => $doc];
        $id = $this->postJson($url, $request)->assertAccepted()->json('id');
        $other = $this->postJson($url, $request)->assertAccepted()->json('id');
        Artisan::call('aldente:worker', ['--once' => true]);
        self::assertIsString($id);
        self::assertIsString($other);
        $preview = $this->getJson("$url/$id")->assertJsonPath('status', 'completed')->assertJsonPath('pdfPreviews.0.node', 'b')->assertJsonPath('outputs', [])->assertDontSee('private')->json('pdfPreviews.0.id');
        self::assertSame([], $disk->allFiles('aldente/results'));
        self::assertNotSame(PdfFixture::BYTES, DB::table('aldente_pdf_previews')->value('contents'));
        self::assertIsString($preview);
        $path = "$url/$id/previews/$preview";
        $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertContent(PdfFixture::BYTES);
        $this->get("$url/$other/previews/$preview")->assertNotFound();
        $this->asUser(2);
        $this->get($path)->assertNotFound();
        Run::query()->where('uuid', $id)->delete();
        $this->assertDatabaseCount('aldente_pdf_previews', 0);
        $this->asUser(1);
        $request['document']['root']['nodes'][] = ['id' => 'c', 'type' => 'save_pdf_v1', 'position' => ['x' => 0, 'y' => 0], 'values' => (object) ['filename' => 'invalid.txt']];
        $request['document']['root']['cables'][] = ['from' => ['node' => 'b', 'port' => 'pdf'], 'to' => ['node' => 'c', 'port' => 'pdf']];
        $this->postJson($url, $request)->assertUnprocessable()->assertJsonPath('message', 'The result filename must end in .pdf');
    }

    public function test_save_templates_overwrite_isolated_paths_and_recovery_tracks_the_exact_run(): void
    {
        $this->asUser(1);
        $this->travelTo(new Carbon('2026-12-22 14:05:06'));
        $disk = Storage::fake('local');
        config(['aldente.nodes' => [Graph\Nodes\Values\Text::class, SaveText::class]]);
        $doc = $this->graph('text_v1');
        $doc['root']['nodes'][0]['values'] = new stdClass;
        $doc['root']['nodes'][] = ['id' => 'b', 'type' => 'save_text_v1', 'position' => ['x' => 0, 'y' => 0], 'values' => (object) ['filename' => 'myfolder/mytext-<DD-MM-YYYY>.txt', 'workflow' => 'sidecar']];
        $doc['root']['cables'][] = ['from' => ['node' => 'a', 'port' => 'result'], 'to' => ['node' => 'b', 'port' => 'text']];
        $doc['interface'] = ['inputs' => [], 'parameters' => [['id' => 'message', 'target' => ['node' => 'a', 'port' => 'text']]], 'outputs' => [['id' => 'saved', 'target' => ['node' => 'b', 'port' => 'path']]]];
        $base = '/internal/flows';
        $job = ['workflow' => (string) Str::uuid(), 'name' => 'Note', 'inputs' => ['message' => 'Grüezi']];
        $this->postJson("$base/results/check", ['document' => $doc, 'inputs' => new stdClass])->assertJsonPath('0.exists', false)->assertJsonPath('0.name', 'myfolder/mytext-22-12-2026.txt');
        $id = $this->postJson("$base/runs", $job + ['document' => $doc])->assertStatus(202)->json('id');
        if (! is_string($id)) {
            self::fail('Missing run');
        }
        Artisan::call('aldente:worker', ['--once' => true]);
        $first = $this->getJson("$base/runs/$id")->assertJsonPath('status', 'completed')->assertJsonPath('files.0.workflow', 'Note')->assertJsonPath('files.0.sidecar', true);
        $path = $first->json('outputs.0.value');
        $key = $first->json('files.0.id');
        if (! is_string($path) || ! is_string($key)) {
            self::fail('Missing file');
        }
        self::assertStringEndsWith('myfolder/mytext-22-12-2026.txt', $path);
        self::assertSame('Grüezi', $disk->get($path));
        $sidecar = dirname($path).'/mytext-22-12-2026.aldente.json';
        $json = $disk->get($sidecar);
        if (! is_string($json)) {
            self::fail('Missing workflow');
        }
        self::assertJsonStringEqualsJsonString(json_encode($doc + ['runInputs' => $job['inputs']], JSON_THROW_ON_ERROR), $json);
        $download = $this->get("$base/results/$key/file")->assertDownload('mytext-22-12-2026.txt');
        $snapshot = $this->get("$base/results/$key/workflow")->assertDownload('mytext-22-12-2026.aldente.json');
        $this->asUser(2);
        $this->getJson("$base/results")->assertJsonCount(0, 'items');
        $this->get("$base/results/$key/file")->assertNotFound();
        $this->get("$base/results/$key/workflow")->assertNotFound();
        $this->asUser(1);
        $this->postJson("$base/results/check", ['document' => $doc, 'inputs' => new stdClass])->assertJsonPath('0.exists', true);
        $job['inputs'] = ['message' => 'New'];
        $doc['root']['nodes'][1]['values'] = (object) ['filename' => 'myfolder/mytext-22-12-2026.txt'];
        $this->postJson("$base/runs", $job + ['document' => $doc])->assertStatus(202);
        Artisan::call('aldente:worker', ['--once' => true]);
        self::assertSame('New', $disk->get($path));
        // Laravel sends the body after the controller returns. Run B has now
        // replaced the text and removed the sidecar while both responses waited.
        foreach ([[$download, 'Grüezi'], [$snapshot, $json]] as [$response, $expected]) {
            ob_start();
            try {
                $response->baseResponse->sendContent();
                self::assertSame($expected, ob_get_contents());
            } finally {
                ob_end_clean();
            }
        }
        $this->get("$base/results/$key/workflow")->assertNotFound();
        self::assertSame([$path], $disk->allFiles('aldente/results'));
        $this->getJson("$base/runs/$id")->assertJsonCount(0, 'files');
        $this->get("$base/results/$key/file")->assertNotFound();
        DB::table('aldente_runs')->delete();
        $this->getJson("$base/results")->assertJsonCount(1, 'items')->assertJsonPath('items.0.bytes', 3);
        $disk->delete($path);
        $this->getJson("$base/results")->assertJsonPath('items.0.bytes', null);
        foreach (['../bad.txt', '/bad.txt', 'a/../b', 'bad\\test', '<BAD>.txt', 'x.aldente.json', ''] as $invalid) {
            $doc['root']['nodes'][1]['values'] = (object) ['filename' => $invalid];
            $this->postJson("$base/runs", $job + ['document' => $doc])->assertUnprocessable();
        }
        $this->assertDatabaseCount('aldente_runs', 0);
    }

    public function test_routed_exception_has_a_distinct_terminal_state_and_private_trace(): void
    {
        config(['aldente.nodes' => [Graph\Nodes\Errors\RaiseError::class, Graph\Nodes\Errors\ErrorDetails::class]]);
        $this->asUser(1);
        $doc = $this->graph('raise_error_v1');
        $doc['root']['nodes'][0]['values'] = (object) ['message' => 'private'];
        $doc['root']['nodes'][0]['onError'] = true;
        $doc['root']['nodes'][] = ['id' => 'b', 'type' => 'error_details_v1', 'position' => ['x' => 250, 'y' => 0], 'values' => new stdClass];
        $doc['root']['cables'][] = ['from' => ['node' => 'a', 'port' => 'onError'], 'to' => ['node' => 'b', 'port' => 'error']];
        $url = '/internal/flows/runs';
        $payload = ['workflow' => (string) Str::uuid(), 'name' => 'Errors', 'document' => $doc];
        $this->postJson($url, $payload + ['exceptions' => 'sometimes'])->assertUnprocessable();
        $id = $this->postJson($url, $payload + ['exceptions' => 'unhandled'])->assertStatus(202)->json('id');
        self::assertIsString($id);
        Artisan::call('aldente:worker', ['--once' => true]);
        $this->getJson("$url/$id")->assertJsonPath('status', 'completed_with_errors')->assertJsonPath('done', 2)->assertJsonPath('trace.a', 'routed')->assertDontSee('private');
        $run = Run::query()->where('uuid', $id)->firstOrFail();
        self::assertEquals(new stdClass, $run->detail(false)['trace']);

        $data = $this->space();
        $workflow = $data['active'];
        $doc['interface'] = ['inputs' => [], 'parameters' => [['id' => 'message', 'target' => ['node' => 'a', 'port' => 'message']]], 'outputs' => [['id' => 'kind', 'target' => ['node' => 'b', 'port' => 'exception']]]];
        $data['files'][0]['saved'] = $doc;
        $base = '/internal/flows';
        $this->putJson("$base/workspace", $data)->assertOk();
        Gate::define('aldente.issueKey', fn () => true);
        $token = $this->postJson("$base/workflows/$workflow/key")->assertCreated()->json('token');
        self::assertIsString($token);
        $headers = ['Authorization' => 'Bearer '.$token];
        $remote = $this->postJson("$base/api/workflows/$workflow/runs", ['inputs' => ['message' => 'remote-secret']], $headers)->assertStatus(202)->json('id');
        self::assertIsString($remote);
        Artisan::call('aldente:worker', ['--once' => true]);
        $this->getJson("$base/api/runs/$remote", $headers)->assertOk()->assertJsonPath('status', 'completed_with_errors')->assertJsonPath('outputs.0.value', RuntimeException::class)->assertJsonMissingPath('trace.a')->assertDontSee('remote-secret');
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
        $this->putJson($path, $data, ['X-Aldente-Revision' => $revision])->assertConflict();
        $this->asUser(1);
        $headers = ['X-Aldente-Revision' => $revision];
        $bad = $data;
        $invalid = $this->graph();
        $invalid['root']['nodes'][0]['values'] = (object) ['name' => 123];
        $bad['files'][0]['saved'] = $invalid;
        $this->putJson($path, $bad, $headers)->assertStatus(422);
        $this->getJson($path)->assertJsonPath('revision', $revision)->assertJsonPath('workspace.files.0.saved.root.nodes.0.values.name', '  AlDente  ');
        $this->putJson($path, $data, $headers)->assertOk();
        $this->putJson($path, $data, $headers)->assertConflict();
    }

    public function test_incomplete_files_keep_wiring_and_overrides_but_cannot_enter_the_queue(): void
    {
        $this->asUser(1);
        $base = '/internal/flows';
        $space = $this->space();
        $id = $space['active'];
        $doc = $this->graph();
        $bind = static fn (string $name, string $node, string $port): array => ['id' => $name, 'target' => compact('node', 'port')];
        $doc['definitions'][] = [
            'id' => 'custom', 'name' => 'Custom', 'graph' => $this->graph('unregistered_v1')['root'],
            'inputs' => [$bind('in', 'a', 'input')], 'outputs' => [$bind('out', 'a', 'result')], 'parameters' => [$bind('who', 'a', 'name')],
        ];
        $doc['root']['nodes'][] = ['id' => 'b', 'type' => 'custom', 'position' => ['x' => 320, 'y' => 0], 'values' => (object) ['who' => 'Ada']];
        $doc['root']['cables'][] = ['from' => ['node' => 'a', 'port' => 'result'], 'to' => ['node' => 'b', 'port' => 'in']];
        $doc['interface'] = ['inputs' => [], 'parameters' => [], 'outputs' => [$bind('answer', 'b', 'out')]];
        $space['files'][0]['saved'] = $space['files'][0]['draft'] = $doc;
        $revision = $this->putJson("$base/workspace", $space)->assertOk()->json('revision');
        $this->getJson("$base/workspace")->assertJsonPath('workspace.files.0.draft.root.nodes.1.values.who', 'Ada')
            ->assertJsonPath('workspace.files.0.saved.root.cables.0.to.port', 'in');
        $this->postJson("$base/runs", ['workflow' => $id, 'name' => 'Test', 'document' => $doc])->assertUnprocessable();
        Gate::define('aldente.issueKey', fn () => true);
        $token = $this->postJson("$base/workflows/$id/key")->assertCreated()->json('token');
        self::assertIsString($token);
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->getJson("$base/api/workflows/$id/schema", $headers)->assertUnprocessable();
        $this->postJson("$base/api/workflows/$id/runs", ['inputs' => ['who' => 'Ada']], $headers)->assertUnprocessable();
        $this->assertDatabaseCount('aldente_runs', 0);

        $invalid = $doc;
        $invalid['root']['cables'][] = $doc['root']['cables'][0];
        $space['files'][0]['draft'] = $invalid;
        $this->putJson("$base/workspace", $space, ['X-Aldente-Revision' => $revision])->assertUnprocessable();
        $doc['root']['cables'][0]['from'] = ['node' => 'a', 'port' => 'bad'];
        $space['files'][0]['draft'] = $doc;
        $this->putJson("$base/workspace", $space, ['X-Aldente-Revision' => $revision])->assertUnprocessable();
    }

    public function test_corrupt_persisted_workspace_is_not_an_invalid_client_request(): void
    {
        $this->asUser(1);
        $path = '/internal/flows/workspace';
        $workspace = $this->space();
        $revision = $this->putJson($path, $workspace)->assertOk()->json('revision');
        DB::table('aldente_workspaces')->where('revision', $revision)->update(['payload' => '{}']);
        $this->withoutExceptionHandling();
        $this->expectException(WorkspaceStorageException::class);
        $this->putJson($path, $workspace, ['X-Aldente-Revision' => $revision]);
    }

    public function test_library_is_append_only(): void
    {
        $this->asUser(1);
        $space = $this->space();
        $def = ['id' => (string) Str::uuid(), 'name' => 'Greeting', 'publication' => ['family' => (string) Str::uuid(), 'version' => 1], 'graph' => $this->graph()['root'], 'inputs' => [], 'outputs' => [], 'parameters' => []];
        $space['releases'][] = ['entry' => $def['id'], 'published' => 10, 'category' => 'Custom', 'description' => '', 'source' => ['file' => $space['active'], 'type' => 'a'], 'bundle' => ['format' => 1, 'root' => ['nodes' => [], 'cables' => []], 'definitions' => [$def]]];
        $path = '/internal/flows/workspace';
        $headers = ['X-Aldente-Revision' => $this->putJson($path, $space)->assertOk()->json('revision')];
        $space['releases'][0]['description'] = 'changed';
        $this->putJson($path, $space, $headers)->assertStatus(422);
        $space['releases'] = [];
        $this->putJson($path, $space, $headers)->assertStatus(422);
    }
}
