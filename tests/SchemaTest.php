<?php

declare(strict_types=1);
use PHPUnit\Framework\TestCase;
use Werft\Graph;
use Werft\Graph\Catalog\Registry;
use Werft\Graph\Compilation\Compiler;
use Werft\Graph\Execution\Runner;
use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\Input;
use Werft\Graph\NodeInterface;
use Werft\Graph\NodeSchema;
use Werft\Graph\Output;
use Werft\Graph\UI\Dropdown;
use Werft\Graph\UI\Group;
use Werft\Graph\UI\Knob;
use Werft\Graph\UI\NumberInput;
use Werft\Graph\UI\Row;
use Werft\Graph\UI\Separator;
use Werft\Graph\UI\Slider;
use Werft\Graph\Validation\InvalidGraph;

interface User {}
final class Person implements User
{
    public string $secret = 'private';
}

final class People implements NodeInterface
{
    public static int $calls = 0;

    public static Person $created;

    public static int $previews = 0;

    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create('people', 'People', 'Tests', outputs: [new Output('person', Person::class, preview: static function (Person $person): string {
            self::$previews++;

            return 'Reviewed preview';
        }), new Output('age', 'int'), new Output('name', 'string')]);
    }

    public function execute(ExecutionContextInterface $context): array
    {
        self::$calls++;
        self::$created = new Person;

        return ['person' => self::$created, 'age' => 12, 'name' => 'Max'];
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

    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create('inspect', 'Inspect', 'Tests', inputs: [new Input('user', User::class)], controls: [self::settings()], outputs: [new Output('label', 'string')]);
    }

    public function execute(ExecutionContextInterface $context): array
    {
        self::$calls++;
        self::$received = $context->getObject('user', User::class);
        $factor = $context->getFloat('factor');
        $age = $context->getInt('age');
        $mode = $context->getString('mode');
        $source = $context->isConnected('age') ? 'wired' : 'local';

        return ['label' => $context->nodeId()." $source $mode ".($factor * $age)];
    }
}

final class BrokenResult implements NodeInterface
{
    public static array $result = [];

    public static function getSchema(): NodeSchema
    {
        return People::getSchema();
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return self::$result;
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
        People::$previews = People::$calls = InspectorNode::$calls = 0;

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
        self::assertSame(0, People::$previews);
        array_pop($doc->root->cables);
        $doc->root->nodes[1]->values->factor = 1;
        self::assertSame('b local two 4', array_column($run->run($doc), 'value', 'id')['b/label']);
        $doc->root->cables = [];
        array_pop($doc->root->nodes);
        self::assertSame('Reviewed preview', $run->run($doc)[0]['value']);
        self::assertSame(1, People::$previews);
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

    public function test_schema_derives_defaults_and_layout(): void
    {
        $schema = NodeSchema::create('word_count', controls: [new Graph\UI\TextInput('text', 'Hi')], outputs: [new Output('words', 'int')]);
        self::assertSame('Word Count', $schema->name);
        self::assertSame('Custom', $schema->category);
        self::assertSame('word_count_v1', $schema->type);
        self::assertSame([['kind' => 'field', 'key' => 'text']], $schema->spec()['layout']);
    }

    public function test_control_and_input_share_a_namespace(): void
    {
        $this->expectException(LogicException::class);
        NodeSchema::create('collision', inputs: [new Input('text', 'string')], controls: [new Graph\UI\TextInput('text', '')], outputs: [new Output('out', 'string')]);
    }

    public function test_wrong_getters_and_unknown_fields_fail_explicitly(): void
    {
        $context = new Graph\Execution\ExecutionContext('test', ['value' => 1, 'flag' => false, 'person' => new Person], []);
        self::assertFalse($context->getBool('flag'));
        self::assertFalse($context->isConnected('flag'));
        foreach ([fn () => $context->getString('value'), fn () => $context->getFloat('value'), fn () => $context->getInt('missing'), fn () => $context->isConnected('missing'), fn () => $context->getObject('person', DateTime::class)] as $get) {
            try {
                $get();
                self::fail('Expected a node author error');
            } catch (LogicException $e) {
                self::assertStringContainsString('test /', $e->getMessage());
            }
        }
    }

    public function test_terminal_objects_without_presenters_are_private(): void
    {
        self::assertSame(User::class, (new Output('user', User::class))->present(new Person));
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
        new NumberInput('qty', 0, 10, 2, 3);
    }
}
