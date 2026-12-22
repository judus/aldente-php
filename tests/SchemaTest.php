<?php

declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use Werft\Graph\Compiler;
use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\Input;
use Werft\Graph\InvalidGraph;
use Werft\Graph\NodeInterface;
use Werft\Graph\NodeResult;
use Werft\Graph\NodeResultInterface;
use Werft\Graph\NodeSchema;
use Werft\Graph\NodeSchemaInterface;
use Werft\Graph\Output;
use Werft\Graph\Registry;
use Werft\Graph\Runner;
use Werft\Graph\UI\Dropdown;
use Werft\Graph\UI\Group;
use Werft\Graph\UI\Knob;
use Werft\Graph\UI\NumberInput;
use Werft\Graph\UI\Row;
use Werft\Graph\UI\Separator;
use Werft\Graph\UI\Slider;

interface User {}
final class Person implements User
{
    public string $secret = 'private';
}

final class People implements NodeInterface
{
    public static int $calls = 0;

    public static Person $created;

    public static function getSchema(): NodeSchemaInterface
    {
        return NodeSchema::create('people', 'People', 'Tests', outputs: [new Output('person', Person::class), new Output('age', 'int'), new Output('name', 'string')]);
    }

    public function execute(): NodeResultInterface
    {
        self::$calls++;
        self::$created = new Person;

        return NodeResult::create(['person' => self::$created, 'age' => 12, 'name' => 'Max'], ['person' => 'Reviewed preview']);
    }
}

final class InspectorNode implements NodeInterface
{
    public static int $calls = 0;

    public static User $received;

    private static function settings(): Group
    {
        return new Group('Settings', [
            new Row([new Slider('age', 0, 20, 2, 4, connectable: true), new Knob('factor', 0.0, 1.0, 0.1, 0.5)]),
            new Separator,
            new Dropdown('mode', ['one' => 'One', 'two' => 'Two'], 'one'),
        ], collapsed: true);
    }

    public static function getSchema(): NodeSchemaInterface
    {
        return NodeSchema::create('inspect', 'Inspect', 'Tests', inputs: [new Input('user', User::class)], controls: [self::settings()], outputs: [new Output('label', 'string')]);
    }

    public function execute(ExecutionContextInterface $context, string $mode, User $user, float $factor, int $age): NodeResultInterface
    {
        self::$calls++;
        self::$received = $user;
        $source = $context->isConnected('age') ? 'wired' : 'local';

        return NodeResult::create(['label' => $context->nodeId()." $source $mode ".($factor * $age)]);
    }
}

final class IncorrectNode implements NodeInterface
{
    public static function getSchema(): NodeSchemaInterface
    {
        return People::getSchema();
    }

    public function execute(int $age): NodeResultInterface
    {
        throw new LogicException;
    }
}

final class BrokenResult implements NodeInterface
{
    public static array $result = [];

    public static function getSchema(): NodeSchemaInterface
    {
        return People::getSchema();
    }

    public function execute(): NodeResultInterface
    {
        return NodeResult::create(self::$result);
    }
}

final class SchemaTest extends TestCase
{
    private function doc(): object
    {
        return json_decode('{"format":1,"definitions":[],"root":{"nodes":[{"id":"a","type":"people_v1","values":{},"position":{"x":1,"y":2}},{"id":"b","type":"inspect_v1","values":{"mode":"two","factor":0.3},"position":{"x":1,"y":2}}],"cables":[{"from":{"node":"a","port":"person"},"to":{"node":"b","port":"user"}},{"from":{"node":"a","port":"age"},"to":{"node":"b","port":"age"}}]}}');
    }

    private function runner(string $source = People::class): Runner
    {
        People::$calls = InspectorNode::$calls = 0;

        return new Runner(new Compiler(new Registry([$source, InspectorNode::class])), fn ($class) => new $class);
    }

    public function test_named_outputs_pass_objects_once_and_inject_context(): void
    {
        $doc = $this->doc();
        $run = $this->runner();
        $values = array_column($run->run($doc), 'value', 'id');
        self::assertSame(['a/name' => 'Max', 'b/label' => 'b wired two 3.6'], $values);
        self::assertSame(People::$created, InspectorNode::$received);
        self::assertSame(1, People::$calls);
        array_pop($doc->root->cables);
        $doc->root->nodes[1]->values->factor = 1;
        self::assertSame('b local two 4', array_column($run->run($doc), 'value', 'id')['b/label']);
        $doc->root->cables = [];
        array_pop($doc->root->nodes);
        self::assertSame('Reviewed preview', $run->run($doc)[0]['value']);
    }

    public function test_named_ports_remain_typed_through_a_composition(): void
    {
        $doc = $this->doc();
        $definition = json_decode('{"id":"nested","name":"Nested","inputs":[],"outputs":[{"id":"result","target":{"node":"source","port":"person"}},{"id":"years","target":{"node":"source","port":"age"}}],"parameters":[]}');
        $child = clone $doc->root->nodes[0];
        $child->id = 'source';
        $definition->graph = (object) ['nodes' => [$child], 'cables' => []];
        $doc->definitions = [$definition];
        $doc->root->nodes[0]->type = 'nested';
        $doc->root->cables[0]->from->port = 'result';
        $doc->root->cables[1]->from->port = 'years';
        self::assertSame(['a/source/name' => 'Max', 'b/label' => 'b wired two 3.6'], array_column($this->runner()->run($doc), 'value', 'id'));
    }

    public function test_schema_and_argument_must_agree(): void
    {
        $this->expectException(LogicException::class);
        new Registry([IncorrectNode::class]);
    }

    public function test_invalid_controls_fail_before_any_node_runs(): void
    {
        foreach ([['age', 3], ['age', 22], ['mode', 'One'], ['factor', 0.31], ['factor', '0.3'], ['unknown', 0]] as [$key,$value]) {
            $doc = $this->doc();
            $doc->root->nodes[1]->values->$key = $value;
            try {
                $this->runner()->run($doc);
                self::fail('Accepted invalid control');
            } catch (InvalidGraph) {
                self::assertSame(0, People::$calls);
                self::assertSame(0, InspectorNode::$calls);
            }
        }
    }

    public function test_invalid_output_or_connected_value_never_reaches_receiver(): void
    {
        $valid = ['person' => new Person, 'age' => 12, 'name' => 'Max'];
        foreach ([[], ['age' => 13] + $valid, ['age' => 1.5] + $valid, ['person' => new stdClass] + $valid, ['extra' => 1] + $valid] as $values) {
            BrokenResult::$result = $values;
            try {
                $this->runner(BrokenResult::class)->run($this->doc());
                self::fail('Accepted invalid output');
            } catch (InvalidGraph) {
                self::assertSame(0, InspectorNode::$calls);
            }
        }
    }

    public function test_discovery_validates_widget_defaults(): void
    {
        $this->expectException(LogicException::class);
        new NumberInput('qty',0,10,2,3);
    }
}
