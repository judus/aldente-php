# Werft Graph PHP

The host explicitly registers trusted node classes and provides a resolver for their constructors. Install with `composer install` and run `composer check`. PHPStan checks the runtime and PHPUnit suites at level `max`.

## Source map

Start with the authoring API in `src/`. NodeInterface and ExecutionContextInterface define the two sides of a call. NodeSchema, Port, Input and Output define the graph contract.

| Folder | Responsibility |
| --- | --- |
| UI | Control definitions, layout and reusable groups |
| Nodes | Built-in node implementations |
| Catalog | Registry of executable classes and their schemas |
| Compilation | Compile workflows and expand compositions into steps and slots |
| Execution | Resolve inputs, run the steps and publish named results |
| Validation | Validate documents, signal types, names and lengths |
| Exceptions | Report workflow, node contract and runtime failures |

## Write a node

Declare the contract in `getSchema()`. Implement the behavior in `execute()`.

```php
<?php

declare(strict_types=1);

use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\NodeInterface;
use Werft\Graph\NodeSchema;
use Werft\Graph\Output;
use Werft\Graph\UI\TextInput;

final class WordCount implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create(
            id: 'word_count',
            controls: [new TextInput('text', default: 'Hello Werft', connectable: true)],
            outputs: [new Output('words', 'int'), new Output('characters', 'int')],
        );
    }

    public function execute(ExecutionContextInterface $context): array
    {
        $text = $context->getString('text');

        return [
            'words' => count(preg_split('/\s+/u', $text, flags: PREG_SPLIT_NO_EMPTY)),
            'characters' => mb_strlen($text, 'UTF-8'),
        ];
    }
}
```

The immutable schema derives **Word Count** from `word_count`. The category defaults to **Custom** and the version defaults to 1, giving the catalog key `word_count_v1`. Supply `name`, `category` or `version` when needed. Use stable snake_case IDs. Keep schema construction pure and independent of request state. Inject application services through the constructor.

## Read values

Inputs and controls share one namespace. For a required socket use `inputs: [new Input('text', 'string')]`. A control supplies its local value. Setting `connectable: true` also creates an optional socket that overrides that value while connected. All three cases use the same getter.

| Declared type | Context call |
| --- | --- |
| string | `$context->getString('text')` |
| int | `$context->getInt('copies')` |
| float | `$context->getFloat('gain')` |
| bool | `$context->getBool('uppercase')` |
| PHP class or interface | `$context->getObject('user', UserInterface::class)` |

Use `$context->isConnected('text')` when behavior depends on a cable. `$context->nodeId()` includes the expanded instance path. An unknown name or incompatible getter raises `InvalidContextAccess` when read. Values are never coerced by a getter.

## Reuse controls

Controls appear in declaration order. A shared factory can return immutable widgets, groups or rows. For example, add this method to a Composer-autoloaded class and use `controls: [Formatting::settings()]`.

```php
public static function settings(): Group
{
    return new Group('Format', [
        new Dropdown('mode', ['keep' => 'Original', 'upper' => 'Uppercase'], 'keep'),
        new Row([
            new Slider('copies', min: 1, max: 10, step: 1, default: 2),
            new Knob('spacing', min: 0, max: 5, step: 1, default: 1),
        ]),
    ], collapsed: true);
}
```

Import these elements from `Werft\Graph\UI`. Other elements include Toggle, NumberInput and Separator. Every field accepts an optional label. Dropdown keys are the returned strings. Use consistent integers or floats for range endpoints, step and default. The step must divide the range. Text controls and option keys are limited to 120 UTF-16 units.

## Return values and present objects

Return exactly the names and types declared by the outputs. The runner validates the whole array before delivery. Sockets accept string, bool, JavaScript-safe int, finite float and autoloadable PHP classes or interfaces.

A `Person` output can connect to `new Input('user', UserInterface::class)` when Person implements UserInterface. Fanout shares object identity during a synchronous run. Treat shared objects as immutable. Workflow JSON contains graph structure and scalar controls only.

Exposed objects display their declared type by default. An optional presentation callback on the output may expose a safe UTF-8 string. It runs for exposed results and when inspecting an output at a breakpoint. The connected value remains the original object.

```php
new Output('person', Person::class, preview: static fn (Person $person): string => $person->publicName())
```

## Validation and execution

Compilation checks workflow structure, composition bindings, cycles, assignability, overrides and control constraints. Drafts may have unplugged sockets. Runner checks required connections before resolving any handler and validates wired controls before invoking the receiver. Each node executes once per run. Only explicit workflow bindings publish values. Nodes may declare no outputs and return an empty array.

Nodes enforce domain rules and permissions. A late failure cannot roll back earlier side effects. Limits are 500 expanded nodes, 256 KiB of workflow JSON and 4 MiB of cumulative string outputs and previews. Object memory and execution time remain the host's responsibility.

## Handling failures

All runtime exceptions defined by Werft implement `Werft\Graph\Exceptions\GraphException`. Import the following classes from `Werft\Graph\Exceptions`.

| Exception | What to do |
| --- | --- |
| `InvalidGraph` | Ask the author to correct the workflow. The subclasses `MissingInput` and `InvalidControl` expose `nodeId` and `field`. |
| `OutputLimitExceeded` | Reduce the output size. Inspect `nodeId` and `output`. |
| `InvalidNodeSchema`, `InvalidRegistration` | Fix a node declaration, catalog registration or constructor resolver. |
| `InvalidContextAccess`, `InvalidNodeOutput` | Fix the node implementation. Inspect `nodeId` and either `field` or `output`. |
| `SchemaLoadException` | Check the deployment of the packaged schema files. |

Exceptions from application services and node code propagate to the host. Catch only failures your application can handle.

In 0.6, import `InvalidGraph` from `Exceptions` instead of `Validation`. Direct calls to `Control::read` and `Output::present` require the node ID as the second argument. The runner supplies it for node authors.

## Workflow interface and observation

The optional root-level `interface` shares the binding format of a composition. All three lists are required when it is present. Targets use stable IDs in the root graph. A target on a composition follows its existing public binding through nested definitions.

```json
{
  "interface": {
    "inputs": [],
    "parameters": [{"id":"message","target":{"node":"source","port":"text"}}],
    "outputs": [{"id":"answer","target":{"node":"transform","port":"result"}}]
  }
}
```

Use `inputs` for open sockets and `parameters` for controls. They share one namespace. Each name starts with an ASCII letter, followed by up to 63 letters, digits or underscores. A control defaults to the value saved in the document. Unconnected sockets without defaults require a value. An output can feed another node and be published simultaneously.

```php
$schema = $compiler->compile($workflow)->schema();
$results = $runner->run($workflow, ['message' => 'Hello']);
```

The optional third argument is a closure receiving an `Execution\Frame` before and after each invocation. Before execution, `outputs` is null. Afterward the frame contains validated outputs, including native PHP objects. `inspect()` returns scalar previews. Keep object references inside the process. A host can wait in the callback to pause before the next node. Each invocation gets fresh runtime values.
