<?php

declare(strict_types=1);
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Graph\Exceptions\InvalidRegistration;
use Maduser\Aldente\Laravel\AldenteServiceProvider;
use Maduser\Aldente\Laravel\Execution\Worker;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SourceTest extends TestCase
{
    private const URL = '/aldente/sources/MyText';

    private const CODE = <<<'NODE'
<?php
declare(strict_types=1);
namespace Maduser\Aldente\Nodes;
use Maduser\Aldente\UI;
use Maduser\Aldente\Graph;

final class MyText implements Graph\NodeInterface {
    public static function getSchema():Graph\NodeSchema{
        return Graph\NodeSchema::create('my_text',controls:[new UI\TextInput('value','hello'),new UI\Toggle('upper',true)],outputs:[new Graph\Output('result','string')]);
    }
    public function execute(Graph\ExecutionContextInterface $context):array {
        $value = $context->getString('value');
        return ['result'=>$context->getBool('upper') ? strtoupper($value) : $value];
    }
}

NODE;

    private string $dir;

    protected function getPackageProviders($app): array
    {
        return [AldenteServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/aldente-nodes-'.bin2hex(random_bytes(12));
        config(['aldente.source_directory' => $this->dir, 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        Gate::define('aldente.editSource', fn (GenericUser $user) => $user->getAuthIdentifier() === 1);
        $this->actingAs(new GenericUser(['id' => 1]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_editor_authorization_is_separate_from_execution(): void
    {
        $this->actingAs(new GenericUser(['id' => 2]));
        $this->getJson(self::URL)->assertForbidden();
        $this->putJson(self::URL, ['revision' => null, 'source' => self::CODE])->assertForbidden();
        self::assertDirectoryDoesNotExist($this->dir);
    }

    public function test_invalid_host_registration_is_not_reported_as_bad_source(): void
    {
        config(['aldente.nodes' => [stdClass::class]]);
        $this->withoutExceptionHandling();
        $this->expectException(InvalidRegistration::class);
        try {
            $this->putJson(self::URL, ['revision' => null, 'source' => self::CODE]);
        } finally {
            self::assertFileDoesNotExist($this->dir.'/MyText.php');
        }
    }

    public function test_source_revisions_and_diagnostics_preserve_the_file(): void
    {
        $first = $this->putJson(self::URL, ['revision' => null, 'source' => self::CODE])->assertCreated()->assertJsonPath('type', 'my_text_v1')->assertJsonPath('spec.controls.1.kind', 'toggle');
        $revision = $first->json('revision');
        $path = $this->dir.'/MyText.php';
        self::assertSame(self::CODE, file_get_contents($path));
        $this->getJson(self::URL)->assertJsonPath('source', self::CODE);
        $this->putJson(self::URL, ['revision' => null, 'source' => self::CODE])->assertConflict();
        $this->putJson(self::URL, ['revision' => $revision, 'source' => str_replace('return', 'return +;', self::CODE)])->assertStatus(422)->assertJsonStructure(['message', 'line']);
        foreach (['my_text' => 'other', 'Graph\ExecutionContextInterface $context' => 'string $context', '):array' => '):string', 'MyText' => 'Other', 'final class' => 'echo 1; final class', 'execute' => 'process', 'new UI\Toggle' => 'new UI\Missing'] as $a => $b) {
            $this->putJson(self::URL, ['revision' => $revision, 'source' => str_replace($a, $b, self::CODE)])->assertStatus(422);
        }
        self::assertSame(self::CODE, file_get_contents($path));
        $next = str_replace('hello', 'from IDE', self::CODE);
        file_put_contents($path, $next);
        $this->putJson(self::URL, ['revision' => $revision, 'source' => self::CODE])->assertConflict();
        self::assertSame($next, file_get_contents($path));
        $this->putJson(self::URL, ['revision' => hash('sha256', $next), 'source' => self::CODE])->assertOk();
        $this->putJson('/aldente/sources/Second', ['revision' => null, 'source' => str_replace('MyText', 'Second', self::CODE)])->assertStatus(422);
        self::assertFileDoesNotExist($this->dir.'/Second.php');
    }

    public function test_catalog_and_execution_share_the_same_schema(): void
    {
        $this->putJson(self::URL, ['revision' => null, 'source' => self::CODE])->assertCreated();
        config(['database.default' => 'testing']);
        Artisan::call('migrate');
        $catalog = $this->getJson('/aldente/catalog')->assertJsonPath('my_text_v1.source', 'MyText');
        self::assertTrue(class_exists('Maduser\Aldente\Nodes\MyText', false));
        $doc = ['format' => 1, 'definitions' => [], 'root' => ['nodes' => [['type' => 'my_text_v1', 'id' => 'a', 'position' => ['x' => 0, 'y' => 0], 'values' => (object) []]], 'cables' => []]];
        $doc['interface'] = ['inputs' => [], 'parameters' => [], 'outputs' => [['id' => 'answer', 'target' => ['node' => 'a', 'port' => 'result']]]];
        $id = $this->postJson('/aldente/runs', ['workflow' => (string) Str::uuid(), 'name' => 'Test', 'document' => $doc])->assertStatus(202)->json('id');
        if (! is_string($id)) {
            self::fail('Missing id');
        }
        (new Worker)->once((string) Str::uuid());
        self::assertSame($id, Worker::pending()?->uuid);
        Artisan::call('aldente:worker', ['--once' => true, '--run' => $id]);
        self::assertNull(Worker::pending());
        $this->getJson('/aldente/runs/'.$id)->assertJsonPath('outputs.0.value', 'HELLO');
        $native = app(Registry::class)->get('my_text_v1') ?? self::fail('Missing saved node');
        self::assertSame('Maduser\Aldente\Nodes\MyText', $native->class);
        self::assertSame($native->schema->spec() + ['source' => 'MyText'], $catalog->json('my_text_v1'));
    }
}
