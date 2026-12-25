<?php

declare(strict_types=1);
use Maduser\Aldente\Graph;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Graph\Exceptions\InvalidContextAccess;
use Maduser\Aldente\Graph\Exceptions\InvalidControl;
use Maduser\Aldente\Graph\Exceptions\InvalidNodeOutput;
use Maduser\Aldente\Graph\Exceptions\InvalidNodeSchema;
use Maduser\Aldente\Graph\Exceptions\InvalidRegistration;
use Maduser\Aldente\Graph\Execution\Runner;
use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\Input;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\Output;
use Maduser\Aldente\UI;
use Maduser\Aldente\UI\Dropdown;
use Maduser\Aldente\UI\Group;
use Maduser\Aldente\UI\Knob;
use Maduser\Aldente\UI\NumberInput;
use Maduser\Aldente\UI\Row;
use Maduser\Aldente\UI\Separator;
use Maduser\Aldente\UI\Slider;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/WorkflowFixtures.php';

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
    /** @var array<string, string|int|float|object> */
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
    use WorkflowFixtures;

    /** @param array<string,string|float|int> $values */
    private function example(array $values = [], bool $wireAge = true): object
    {
        $cables = [$this->wire('a', 'b', 'user', 'person')];
        if ($wireAge) {
            $cables[] = $this->wire('a', 'b', 'age', 'age');
        }

        return $this->doc([$this->block('a', 'people_v1'), $this->block('b', 'inspect_v1', $values + ['mode' => 'two', 'factor' => 0.3])], $cables, outputs: [$this->binding('name', 'a', 'name'), $this->binding('label', 'b', 'label')]);
    }

    /** @param class-string<NodeInterface> $source */
    private function runner(string $source = People::class): Runner
    {
        People::$previews = People::$calls = InspectorNode::$calls = 0;

        return new Runner(new Compiler(new Registry([$source, InspectorNode::class])), fn ($class) => new $class);
    }

    public function test_bottom_row_orders_inputs_and_outputs_without_changing_their_roles(): void
    {
        $spec = NodeSchema::create('processor', inputs: [new Input('back', 'string')], outputs: [new Output('item', 'int')], bottomPorts: ['item', 'back'])->spec();
        self::assertSame(['item', 'back'], $spec['bottomPorts']);
    }

    public function test_bottom_ports_must_be_unambiguous_standalone_sockets(): void
    {
        foreach ([['missing'], ['same'], ['field'], ['out', 'out']] as $ports) {
            try {
                NodeSchema::create('bad', inputs: [new Input('same', 'int')], outputs: [new Output('same', 'int'), new Output('out', 'int')], controls: [new UI\Toggle('field', true, connectable: true)], bottomPorts: $ports);
                self::fail('Invalid bottom port accepted');
            } catch (InvalidNodeSchema $e) {
                self::assertStringContainsString('bottom port', $e->getMessage());
            }
        }
    }

    public function test_named_outputs_pass_objects_once_and_inject_context(): void
    {
        $doc = $this->example();
        $run = $this->runner();
        $values = array_column($run->run($doc), 'value', 'id');
        self::assertSame(['name' => 'Max', 'label' => 'b wired two 3.6'], $values);
        self::assertSame(People::$created, InspectorNode::$received);
        self::assertSame(1, People::$calls);
        self::assertSame(0, People::$previews);
        $doc = $this->example(['factor' => 1], wireAge: false);
        self::assertSame('b local two 4', array_column($run->run($doc), 'value', 'id')['label']);
        $doc = $this->doc([$this->block('a', 'people_v1')], outputs: [$this->binding('user', 'a', 'person')]);
        self::assertSame('Reviewed preview', $run->run($doc)[0]['value']);
        self::assertSame(1, People::$previews);
    }

    public function test_named_ports_remain_typed_through_a_composition(): void
    {
        $definition = $this->composition('nested', $this->block('source', 'people_v1'), [
            $this->binding('result', 'source', 'person'), $this->binding('years', 'source', 'age'),
        ]);
        $doc = $this->doc(
            [$this->block('a', 'nested'), $this->block('b', 'inspect_v1', ['mode' => 'two', 'factor' => 0.3])],
            [$this->wire('a', 'b', 'user', 'result'), $this->wire('a', 'b', 'age', 'years')],
            [$definition], [$this->binding('label', 'b', 'label')],
        );
        self::assertSame(['label' => 'b wired two 3.6'], array_column($this->runner()->run($doc), 'value', 'id'));
    }

    public function test_generic_branch_preserves_native_objects_through_a_composition_and_an_interface_merge(): void
    {
        $compiler = new Compiler(new Registry([People::class, Graph\Nodes\Flow\IfElse::class, Graph\Nodes\Flow\Merge::class, InspectorNode::class]));
        $runner = new Runner($compiler, fn ($class) => new $class);
        $router = $this->composition('branch', $this->block('fork', 'if_else_v1'), [
            $this->binding('yes', 'fork', 'true'), $this->binding('no', 'fork', 'false'),
        ]);
        $router->inputs = [$this->binding('item', 'fork', 'value')];
        $join = $this->block('join', 'merge_v1');
        $join->asType = User::class;
        $doc = $this->doc([$this->block('people', 'people_v1'), $this->block('route', 'branch'), $join, $this->block('sink', 'inspect_v1')], [
            $this->wire('people', 'route', 'item', 'person'), $this->wire('route', 'join', 'a', 'yes'), $this->wire('route', 'join', 'b', 'no'), $this->wire('join', 'sink', 'user'),
        ], [$router], [$this->binding('user', 'join', 'result')]);
        $incomplete = new Compiler(new Registry([Graph\Nodes\Flow\IfElse::class, Graph\Nodes\Flow\Merge::class, InspectorNode::class]));
        $incomplete->validateForStorage($doc);
        self::assertSame(User::class, $compiler->compile($doc)->schema()['outputs'][0]['type'] ?? null);
        $runner->run($doc);
        self::assertSame(People::$created, InspectorNode::$received);
    }

    public function test_schema_derives_defaults_and_layout(): void
    {
        $schema = NodeSchema::create('word_count', controls: [new UI\TextInput('text', 'Hi')], outputs: [new Output('words', 'int')]);
        self::assertSame('Word Count', $schema->name);
        self::assertSame('Custom', $schema->category);
        self::assertSame('word_count_v1', $schema->type);
        self::assertSame([['kind' => 'field', 'key' => 'text']], $schema->spec()['layout']);
    }

    public function test_control_and_input_share_a_namespace(): void
    {
        $this->expectException(InvalidNodeSchema::class);
        NodeSchema::create('collision', inputs: [new Input('text', 'string')], controls: [new UI\TextInput('text', '')], outputs: [new Output('out', 'string')]);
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
            } catch (InvalidContextAccess $e) {
                self::assertSame('test', $e->nodeId);
                self::assertNotEmpty($e->field);
                self::assertStringContainsString('test /', $e->getMessage());
            }
        }
    }

    public function test_terminal_objects_without_presenters_are_private(): void
    {
        self::assertSame(User::class, (new Output('user', User::class))->present(new Person, 'a'));
    }

    public function test_invalid_controls_fail_before_any_node_runs(): void
    {
        foreach ([['age', 3], ['age', 22], ['mode', 'One'], ['factor', 0.31], ['factor', '0.3'], ['unknown', 0]] as [$key,$value]) {
            $doc = $this->example([$key => $value]);
            try {
                $this->runner()->run($doc);
                self::fail('Accepted invalid control');
            } catch (InvalidControl $e) {
                self::assertSame('b', $e->nodeId);
                self::assertSame($key, $e->field);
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
                $this->runner(BrokenResult::class)->run($this->example());
                self::fail('Accepted invalid output');
            } catch (InvalidControl|InvalidNodeOutput $e) {
                if ($e instanceof InvalidControl) {
                    self::assertSame(13, $values['age'] ?? null);
                    self::assertSame('age', $e->field);
                } else {
                    self::assertSame('a', $e->nodeId);
                    self::assertNotEmpty($e->output);
                }
                self::assertSame(0, InspectorNode::$calls);
            }
        }
    }

    public function test_invalid_preview_names_the_node_and_output(): void
    {
        $port = new Output('person', Person::class, preview: static fn (Person $person) => $person);
        try {
            $port->present(new Person, 'a');
            self::fail('Object preview was accepted');
        } catch (InvalidNodeOutput $e) {
            self::assertSame('a', $e->nodeId);
            self::assertSame('person', $e->output);
        }
    }

    public function test_duplicate_registration_has_its_own_error(): void
    {
        $this->expectException(InvalidRegistration::class);
        new Registry([People::class, People::class]);
    }

    public function test_discovery_validates_widget_defaults(): void
    {
        $this->expectException(InvalidNodeSchema::class);
        new NumberInput('qty', 0, 10, 2, 3);
    }
}
