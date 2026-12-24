<?php

declare(strict_types=1);
use Maduser\Aldente\Graph;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Graph\Execution\Runner;
use Maduser\Aldente\Graph\Nodes\Text\ChangeCase;
use Maduser\Aldente\Graph\Nodes\Text\Join;
use Maduser\Aldente\Graph\Nodes\Text\Length;
use Maduser\Aldente\Graph\Nodes\Values\Integer;
use Maduser\Aldente\Graph\Nodes\Values\Text;
use Maduser\Aldente\UI;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/WorkflowFixtures.php';

final class Counted implements Graph\NodeInterface
{
    public static int $calls = 0;

    public static function getSchema(): Graph\NodeSchema
    {
        return Graph\NodeSchema::create('counted', 'Counted', 'Tests', controls: [new UI\TextInput('value', 'x')], outputs: [new Graph\Output('result', 'string')]);
    }

    public function execute(Graph\ExecutionContextInterface $context): array
    {
        self::$calls++;

        return ['result' => $context->getString('value')];
    }
}
final class RuntimeTest extends TestCase
{
    use WorkflowFixtures;

    private Runner $runner;

    protected function setUp(): void
    {
        Counted::$calls = 0;
        $this->runner = new Runner(new Compiler(new Registry([Text::class, Integer::class, ChangeCase::class, Join::class, Length::class, Counted::class])), fn ($class) => new $class);
    }

    public function test_integer_defaults_to_zero_and_preserves_safe_integers(): void
    {
        foreach ([null, -9_007_199_254_740_991, -1, 42, 9_007_199_254_740_991] as $value) {
            $node = $this->block('number', 'integer_v1', $value === null ? [] : ['value' => $value]);
            $doc = $this->doc([$node], outputs: [$this->binding('value', 'number', 'result')]);
            self::assertSame($value ?? 0, $this->runner->run($doc)[0]['value']);
        }
    }

    public function test_integer_rejects_fractional_unsafe_and_string_values(): void
    {
        foreach ([1.5, '7', 9_007_199_254_740_992, -9_007_199_254_740_992] as $value) {
            $node = $this->block('number', 'integer_v1', ['value' => $value]);
            try {
                $this->runner->run($this->doc([$node]));
                self::fail('Invalid integer accepted');
            } catch (Graph\Exceptions\InvalidControl $e) {
                self::assertSame('value', $e->field);
            }
        }
    }

    public function test_geometry_is_validated_but_does_not_affect_execution(): void
    {
        $source = $this->block('a', 'text_v1', ['text' => 'layout']);
        $source->title = 'Alternate title';
        $source->tint = '#ffaa88';
        $source->collapsed = true;
        $source->size = (object) ['width' => 450, 'height' => 320];
        $wire = $this->wire('a', 'b');
        $wire->waypoints = [(object) ['x' => -50, 'y' => 25]];
        $doc = $this->doc([$source, $this->block('b', 'case_v1')], [$wire], outputs: [$this->binding('text', 'b', 'result')]);
        self::assertSame('LAYOUT', $this->runner->run($doc)[0]['value']);
        $wire->waypoints = [(object) ['x' => 50]];
        $this->expectException(InvalidGraph::class);
        $this->runner->run($doc);
    }

    public function test_node_tint_requires_a_hex_color(): void
    {
        $node = $this->block('a', 'text_v1');
        $node->tint = 'red';
        $this->expectException(InvalidGraph::class);
        $this->runner->run($this->doc([$node]));
    }

    public function test_visual_objects_are_inert_and_frame_references_are_checked(): void
    {
        $doc = $this->doc([$this->block('a', 'text_v1')], outputs: [$this->binding('value', 'a', 'result')]);
        $before = $this->runner->run($doc);
        $frame = (object) ['id' => 'frame', 'kind' => 'frame', 'members' => ['a'], 'tint' => '#456abc', 'text' => 'Group', 'position' => (object) ['x' => 0, 'y' => 0]];
        $doc->root->annotations = [$frame];
        self::assertSame($before, $this->runner->run($doc));
        $frame->members = ['missing'];
        $this->expectException(InvalidGraph::class);
        $this->runner->run($doc);
    }

    public function test_nested_instances_and_overrides(): void
    {
        $source = $this->block('a', 'text_v1');
        $inner = $this->composition('inner', $source, [$this->binding('out', 'a', 'result')], [$this->binding('title', 'a', 'text')]);
        $outer = $this->composition('outer', $this->block('b', 'inner'), [$this->binding('out', 'b', 'out')], [$this->binding('value', 'b', 'title')]);
        $doc = $this->doc([$this->block('first', 'outer', ['value' => 'hello']), $this->block('last', 'case_v1')], [$this->wire('first', 'last', 'text', 'out')], [$outer, $inner], [$this->binding('text', 'last', 'result')]);
        self::assertSame('HELLO', $this->runner->run($doc)[0]['value']);
        $source->type = 'outer';
        $this->expectException(InvalidGraph::class);
        $this->runner->run($doc);
    }

    public function test_binding_defaults_overrides_and_boundaries(): void
    {
        $doc = $this->doc([$this->block('a', 'counted_v1'), $this->block('b', 'case_v1')], [$this->wire('a', 'b')]);
        self::assertSame([], $this->runner->run($doc));
        $doc->interface = (object) ['inputs' => [], 'parameters' => [$this->binding('title', 'a', 'value')], 'outputs' => [$this->binding('original', 'a', 'result'), $this->binding('upper', 'b', 'result')]];
        $events = [];
        $result = $this->runner->run($doc, ['title' => 'hello'], function (Graph\Execution\Frame $frame) use (&$events): void {
            $events[] = [$frame->id, $frame->outputs !== null];
        });
        self::assertSame(['original' => 'hello', 'upper' => 'HELLO'], array_column($result, 'value', 'id'));
        self::assertSame([['a', false], ['a', true], ['b', false], ['b', true]], $events);
        self::assertSame('x', $this->runner->run($doc)[0]['value']);
        $this->expectException(InvalidGraph::class);
        $this->runner->run($doc, ['private' => 1]);
    }

    public function test_fanout_evaluates_once(): void
    {
        $doc = $this->doc([$this->block('a', 'counted_v1'), $this->block('b', 'join_v1')], [$this->wire('a', 'b', 'first'), $this->wire('a', 'b', 'second')], outputs: [$this->binding('joined', 'b', 'result')]);
        self::assertSame('x x', $this->runner->run($doc)[0]['value']);
        self::assertSame(1, Counted::$calls);
    }

    public function test_missing_input_identifies_the_field_before_execution(): void
    {
        try {
            $this->runner->run($this->doc([$this->block('a', 'counted_v1'), $this->block('b', 'case_v1')]));
            self::fail('Expected a missing connection');
        } catch (Graph\Exceptions\MissingInput $e) {
            self::assertSame('b', $e->nodeId);
            self::assertSame('text', $e->field);
            self::assertSame(0, Counted::$calls);
        }
    }

    public function test_invalid_graphs_never_invoke_handlers(): void
    {
        $first = $this->block('a', 'counted_v1');
        $b = $this->block('b', 'case_v1');
        $c = $this->block('c', 'case_v1');
        foreach ([
            $this->doc([$first, $b]),
            $this->doc([$first, $this->block('b', 'missing')]),
            $this->doc([$first, $this->block('b', 'text_v1', ['text' => 12])]),
            $this->doc([$first, $this->block('b', 'length_v1'), $c], [$this->wire('a', 'b'), $this->wire('b', 'c')]),
            $this->doc([$first, $b, $c], [$this->wire('b', 'c'), $this->wire('c', 'b')]),
            $this->doc([$first, (object) ['id' => 'b']]),
            $this->doc([$first, $first]),
        ] as $doc) {
            try {
                $this->runner->run($doc);
                self::fail('Accepted invalid graph');
            } catch (InvalidGraph $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
        self::assertSame(0, Counted::$calls);
    }
}
