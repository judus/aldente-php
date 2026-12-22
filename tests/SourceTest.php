<?php

declare(strict_types=1);
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Orchestra\Testbench\TestCase;
use Werft\Graph\Operation;
use Werft\Laravel\WerftServiceProvider;

final class SourceTest extends TestCase
{
    private const URL = '/werft/sources/MyText';

    private const CODE = <<<'NODE'
<?php
declare(strict_types=1);
namespace Werft\Nodes;
use Werft\Graph\Node;

#[Node('my_text_v1','My text','Custom')]
final class MyText {
    public function __invoke(string $value='hello', bool $upper=true):string {
        return $upper?strtoupper($value):$value;
    }
}

NODE;

    private string $dir;

    protected function getPackageProviders($app): array
    {
        return [WerftServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/werft-nodes-'.bin2hex(random_bytes(12));
        config(['werft.source_directory' => $this->dir, 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        Gate::define('werft.editSource', fn ($user) => $user->id === 1);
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

    public function test_source_revisions_and_diagnostics_preserve_the_file(): void
    {
        $first = $this->putJson(self::URL, ['revision' => null, 'source' => self::CODE])->assertCreated()->assertJsonPath('type', 'my_text_v1')->assertJsonPath('spec.controls.1.kind', 'toggle');
        $revision = $first->json('revision');
        $path = $this->dir.'/MyText.php';
        self::assertSame(self::CODE, file_get_contents($path));
        $this->getJson(self::URL)->assertJsonPath('source', self::CODE);
        $this->putJson(self::URL, ['revision' => null, 'source' => self::CODE])->assertConflict();
        $this->putJson(self::URL, ['revision' => $revision, 'source' => str_replace('return', 'return +;', self::CODE)])->assertStatus(422)->assertJsonStructure(['message', 'line']);
        foreach (['my_text_v1' => 'other_v1', 'string $value' => 'int $value', 'MyText' => 'Other', 'final class' => 'echo 1; final class', '__invoke' => 'process'] as $a => $b) {
            $this->putJson(self::URL, ['revision' => $revision, 'source' => str_replace($a, $b, self::CODE)])->assertStatus(422);
        }
        self::assertSame(self::CODE, file_get_contents($path));
        $next = str_replace('hello', 'from IDE', self::CODE);
        file_put_contents($path, $next);
        $this->putJson(self::URL, ['revision' => $revision, 'source' => self::CODE])->assertConflict();
        self::assertSame($next, file_get_contents($path));
        $this->putJson(self::URL, ['revision' => hash('sha256', $next), 'source' => self::CODE])->assertOk();
        $this->putJson('/werft/sources/Second', ['revision' => null, 'source' => str_replace('MyText', 'Second', self::CODE)])->assertStatus(422);
        self::assertFileDoesNotExist($this->dir.'/Second.php');
    }

    public function test_file_is_only_loaded_for_a_run_and_uses_native_signatures(): void
    {
        $this->putJson(self::URL, ['revision' => null, 'source' => self::CODE])->assertCreated();
        $catalog = $this->getJson('/werft/catalog')->assertJsonPath('my_text_v1.source', 'MyText');
        self::assertFalse(class_exists('Werft\Nodes\MyText', false));
        $this->postJson('/werft/runs', ['format' => 1, 'definitions' => [], 'root' => ['nodes' => [['type' => 'my_text_v1', 'id' => 'a', 'position' => ['x' => 0, 'y' => 0], 'values' => (object) []]], 'cables' => []]])->assertOk()->assertJsonPath('0.value', 'HELLO');
        $native = Operation::describe('Werft\Nodes\MyText');
        self::assertSame($native->spec() + ['source' => 'MyText'],$catalog->json('my_text_v1'));
    }
}
