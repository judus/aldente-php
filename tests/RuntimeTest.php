<?php

declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use Werft\Graph;
use Werft\Graph\Catalog\Registry;
use Werft\Graph\Compilation\Compiler;
use Werft\Graph\Execution\Runner;
use Werft\Graph\Nodes\ChangeCase;
use Werft\Graph\Nodes\Join;
use Werft\Graph\Nodes\Length;
use Werft\Graph\Nodes\Text;
use Werft\Graph\Validation\InvalidGraph;

final class Counted implements Graph\NodeInterface
{
    public static int $calls = 0;

    public static function getSchema(): Graph\NodeSchema
    {
        return Graph\NodeSchema::create('counted', 'Counted', 'Tests', controls: [new Graph\UI\TextInput('value', 'x')], outputs: [new Graph\Output('result', 'string')]);
    }

    public function execute(Graph\ExecutionContextInterface $context): array
    {
        self::$calls++;

        return ['result' => $context->getString('value')];
    }
}
final class RuntimeTest extends TestCase
{
    private Runner $runner;

    protected function setUp(): void
    {
        Counted::$calls = 0;
        $this->runner = new Runner(new Compiler(new Registry([Text::class, ChangeCase::class, Join::class, Length::class, Counted::class])), fn ($class) => new $class);
    }

    private function block(string $id, string $type, array $values = []): object
    {
        return (object) ['id' => $id, 'type' => $type, 'position' => (object) ['x' => 0, 'y' => 0], 'values' => (object) $values];
    }

    private function wire(string $from, string $to, string $input = 'text', string $output = 'result'): object
    {
        return (object) ['from' => (object) ['node' => $from, 'port' => $output], 'to' => (object) ['node' => $to, 'port' => $input]];
    }

    private function doc(array $nodes, array $cables = [], array $definitions = []): object
    {
        return (object) ['format' => 1, 'root' => (object) compact('nodes', 'cables'), 'definitions' => $definitions];
    }

    public function test_nested_instances_and_overrides(): void
    {
        $inner = json_decode('{"id":"inner","name":"Inner","inputs":[],"outputs":[{"id":"out","target":{"node":"a","port":"result"}}],"parameters":[{"id":"title","target":{"node":"a","port":"text"}}]}');
        $inner->graph = $this->doc([$this->block('a', 'text_v1')])->root;
        $outer = json_decode('{"id":"outer","name":"Outer","inputs":[],"outputs":[{"id":"out","target":{"node":"b","port":"out"}}],"parameters":[{"id":"value","target":{"node":"b","port":"title"}}]}');
        $outer->graph = $this->doc([$this->block('b', 'inner')])->root;
        $doc = $this->doc([$this->block('first', 'outer', ['value' => 'hello']), $this->block('last', 'case_v1')], [$this->wire('first', 'last', 'text', 'out')], [$outer, $inner]);
        self::assertSame('HELLO', $this->runner->run($doc)[0]['value']);
        $inner->graph->nodes[0]->type = 'outer';
        $this->expectException(InvalidGraph::class);
        $this->runner->run($doc);
    }

    public function test_fanout_evaluates_once(): void
    {
        $doc = $this->doc([$this->block('a', 'counted_v1'), $this->block('b', 'join_v1')], [$this->wire('a', 'b', 'first'), $this->wire('a', 'b', 'second')]);
        self::assertSame('x x', $this->runner->run($doc)[0]['value']);
        self::assertSame(1, Counted::$calls);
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
