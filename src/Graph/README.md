# AlDente Graph PHP

The host explicitly registers trusted node classes and provides a resolver for their constructors. Run `composer check` at the package root. PHPStan checks the runtime and PHPUnit suites at level `max`.

## Source map

Start with the authoring API in this directory. NodeInterface and ExecutionContextInterface define the two sides of a call. NodeSchema, Port, Input and Output define the graph contract.

| Folder | Responsibility |
| --- | --- |
| [UI](../UI) | Control definitions, layout and reusable groups |
| Nodes | Built-ins by purpose, listed below |
| Catalog | Registry of executable classes and their schemas |
| Compilation | Compile workflows and expand compositions into steps and slots |
| Execution | Resolve inputs, run the steps and publish named results |
| Validation | Validate documents, signal types, names and lengths |
| Exceptions | Report workflow, node contract and runtime failures |

### Built-in nodes

The registry uses PHP class names. Saved graphs use stable node type IDs. Update imports in custom registries to match the folders under `Maduser\Aldente\Graph\Nodes`.

| Namespace | Implementations |
| --- | --- |
| [Values](Nodes/Values) | Text and Integer |
| [Text](Nodes/Text) | ChangeCase, Join, Length, PreviewText and OutputText |
| [Json](Nodes/Json) | JsonDecode, JsonEncode and JsonExtract |
| [Flow](Nodes/Flow) | Compare, IfElse, Select, Merge, Coalesce, SwitchCase and ValueMap |
| [Collections](Nodes/Collections) | Collect, Flatten, ForEachNode, LoopBreak and LoopContinue |
| [Errors](Nodes/Errors) | ErrorDetails, FailWorkflow and RaiseError |

## Passing a PDF

Declare the render node's output with `outputs: [PdfDocument::output()]` and return `['pdf' => new PdfDocument($bytes)]`. The `Maduser\Aldente\Graph\PdfDocument` object travels unchanged across a cable. A consumer declares `new Input('document', PdfDocument::class)` and reads `$context->getObject('document', PdfDocument::class)`. The output presenter reports the byte count. Construction checks the header and end marker, leaving page parsing to the viewer. Incomplete input raises `InvalidPdf` and can be routed through `onError`.

## Write a node

Declare the contract in `getSchema()`. Implement the behavior in `execute()`.

```php
<?php

declare(strict_types=1);

use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\Output;
use Maduser\Aldente\UI\TextInput;

final class WordCount implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create(
            id: 'word_count',
            controls: [new TextInput('text', default: 'Hello AlDente', connectable: true)],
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

Import these elements from `Maduser\Aldente\UI`. Other elements include Toggle, NumberInput and Separator. Every field accepts an optional label. Dropdown keys are the returned strings. Use consistent integers or floats for range endpoints, step and default. The step must divide the range. Use LineInput for one line and TextInput for multiple lines. ColorInput accepts a #RRGGBB string and offers a swatch and hex editor. The two text fields default to 120 UTF-16 units. Set maxLength up to TextInput::MAX_LENGTH (65,536) for longer values. Dropdown keys remain limited to 120 units.

## Return values and present objects

Return all ordinary outputs under their declared names and types. Conditional outputs can be absent. The runner validates the whole array before delivery. Sockets accept string, bool, JavaScript-safe int, finite float and autoloadable PHP classes or interfaces.

A `Person` output can connect to `new Input('user', UserInterface::class)` when Person implements UserInterface. Fanout shares object identity during a synchronous run. Treat shared objects as immutable. Workflow JSON contains graph structure and scalar controls only.

Exposed objects display their declared type by default. An optional presentation callback on the output may expose a safe UTF-8 string. It runs for exposed results and when inspecting an output at a breakpoint. The connected value remains the original object.

```php
new Output('person', Person::class, preview: static fn (Person $person): string => $person->publicName())
```

## Validation and execution

Compilation checks workflow structure, composition bindings, cycles, assignability, overrides and control constraints. Drafts may have unplugged sockets. Runner checks required connections before resolving any handler and validates wired controls before invoking the receiver. Each active node executes once in its scope, either once per run or once per loop iteration. Only explicit workflow bindings publish values. Nodes may declare no outputs and return an empty array.

Nodes enforce domain rules and permissions. A late failure cannot roll back earlier side effects. Limits are 500 expanded nodes, 256 KiB of workflow JSON and 4 MiB of cumulative string outputs and previews. Object memory and execution time remain the host's responsibility.

## Branches and typed routing

Declare alternative outputs in a named group. Each successful invocation must return exactly one key from that group. An ungrouped `ConditionalOutput` can be omitted independently.

```php
use Maduser\Aldente\Graph\ConditionalOutput;
use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\Input;
use Maduser\Aldente\Graph\TypeVariable;

final class RouteReview implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create(
            id: 'route_review',
            inputs: [new Input('document', TypeVariable::T), new Input('approved', 'bool')],
            outputs: [
                new ConditionalOutput('publish', TypeVariable::T, group: 'review'),
                new ConditionalOutput('revise', TypeVariable::T, group: 'review'),
            ],
        );
    }

    public function execute(ExecutionContextInterface $context): array
    {
        $branch = $context->getBool('approved') ? 'publish' : 'revise';

        return [$branch => $context->get('document')];
    }
}
```

All occurrences of `TypeVariable::T` on a node share one type. The compiler resolves that type from incoming cables after composition expansion. It selects the most specific common assignable type. If unrelated interfaces both match, choose one using the instance's Type menu. An unwired generic workflow input needs an explicit scalar type. Native objects keep their identity.

An omitted output makes its cables inactive. Values such as false, zero and empty strings are active. Required sockets must still be connected or supplied before the run begins. A connected control on an inactive cable has no local fallback.

- `InputPolicy::All` is the default. One inactive input skips the entire node, including construction, and deactivates all its outputs.
- `InputPolicy::Any` runs when at least one input is active. Read `$context->values()` for the active values in declared order and any local controls. `isConnected()` describes wiring even when a source is inactive.
- `Routing::Inputs` adds generic inputs, `Routing::Cases` adds generic conditional outputs in group `case`, and `Routing::Map` supplies lookup entries. Read the ordered rows via `$context->routes()`. Rows have stable `id`, `label` and `value` fields.

`Nodes\Flow\Select` (`select_v1`) chooses between two active values of a common type. The boolean `condition` toggle defaults to true and accepts a cable. The `result` output carries `ifTrue` or `ifFalse` unchanged. Both upstream paths run. An inactive input skips Select. To run only one downstream path, route the value with If / Else and join the active path with Merge.

The runner visits all steps in dependency order. A branch controls its downstream path. Independent sources and side effects upstream of a branch still execute. Unselected public outputs are absent from the result list.

## Typed collections and For Each

Import `CollectionOutput`, `CollectionInput` and `ValueList` from `Maduser\Aldente\Graph`. A producer declares `new CollectionOutput('people', Person::class)` and returns `['people' => new ValueList($people)]` where `$people` is a list. A consumer can declare `new CollectionInput('users', UserInterface::class)` and read `$context->getObject('users', ValueList::class)->items`. The compiler checks element assignability, including class-to-interface relationships. The runner validates every element before downstream execution. Native objects retain identity and collection previews show only the item count. Collect infers its list element type from its incoming cables.

Pass `bottomPorts: ['send', 'index', 'count', 'return']` to `NodeSchema::create` to place standalone input and output sockets in an ordered bottom row. Each ID must uniquely identify a socket. Connectable controls stay on their field rows. Socket placement affects presentation only.

Register `Nodes\Collections\ForEachNode`, `Nodes\Collections\Flatten`, `Nodes\Collections\LoopContinue` and `Nodes\Collections\LoopBreak`.

1. Connect a typed list or JSON array document to `for_each_v1.collection`. The outputs `send`, zero-based `index` and `count` drive the per-item branch. JSON elements, including null, arrive as individual `JsonDocument` values.
2. Wire the processed value back to `return` on the same node. Each active return contributes one entry in input order. `results` is a new list typed by the return cable. `resultCount` counts those entries. An empty collection or an unwired Return produces an empty list. An inactive collection deactivates the loop. Connect Send directly to Return to keep the original items while filtering with Continue or Break.
3. Returning a typed list preserves its boundary. For example, returning `list<Person>` produces `list<list<Person>>`. Connect Results to `flatten_v1.collection` to concatenate the inner lists into `results` of type `list<Person>`. Its `count` is the number of flattened entries. Each Flatten removes exactly one level and accepts up to 100,000 output entries.
4. Wire an active branch to `loop_continue_v1.trigger` to drop the current item or `loop_break_v1.trigger` to stop with previously collected results. Any active value triggers the action, including false. Use If / Else to turn a boolean into an active branch. The runner evaluates control paths and their dependencies before other work. The first active jump wins. Earlier side effects remain committed.
5. `$context->iteration()` gives the current For Each ID, index, count, item and parent iteration. Outside a loop it returns null. Normal `onError` routing applies within each iteration. An unhandled exception stops the run.

Binding builds a schedule after composition expansion. Return can only receive a value from the current iteration. Results and Result count become available after the loop finishes. The deepest input scope owns a node, including terminal branches. Independent dependencies execute in the enclosing scope. Join independent loops through their Results. Only results outside all iterations can be published. Invalid scopes fail before any node runs. Nested loops run sequentially with a shared budget of 10,000 iterations reserved by collection length and 100,000 accumulated entries per run.

## Handling failures

All runtime exceptions defined by AlDente implement `Maduser\Aldente\Graph\Exceptions\GraphException`. Import the following classes from `Maduser\Aldente\Graph\Exceptions`.

| Exception | What to do |
| --- | --- |
| `InvalidGraph` | Ask the author to correct the workflow. The subclasses `MissingInput` and `InvalidControl` expose `nodeId` and `field`. |
| `OutputLimitExceeded` | Reduce the output size. Inspect `nodeId` and `output`. |
| `InvalidNodeSchema`, `InvalidRegistration` | Fix a node declaration, catalog registration or constructor resolver. |
| `InvalidContextAccess`, `InvalidNodeOutput` | Fix the node implementation. Inspect `nodeId` and either `field` or `output`. |
| `SchemaLoadException` | Check the deployment of the packaged schema files. |

The runtime reserves `onError`. Enable it on a node instance and connect it to a handler with `new Input('error', NodeError::class)`. On an application exception from `execute()`, only the error output is active. The handler can read the original validated input values, controls and exception in PHP.

```php
$error = $context->getObject('error', NodeError::class);
$values = $error->context->values();
$user = $error->context->getObject('user', UserInterface::class);
```

The last line assumes the failed node declared a `user` field. `Maduser\Aldente\Graph\NodeError` also exposes `nodeId`, `nodeType`, `occurredAt`, `message`, `code`, `exceptionClass` and `exception`. Object references are live. Keep them on the server. Review which fields are safe to log or publish.

An unwired failure propagates immediately. If every direct receiver is skipped, the original exception propagates when the last receiver is skipped. Use Fail Workflow to terminate explicitly after handling. AlDente contract failures, cancellation, PHP errors such as TypeError, and failures outside the call to `execute()` bypass routing. A composition can expose an inner error socket for handling. Workflow outputs must go through an explicit handler.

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

The optional third argument is a closure receiving an `Execution\Frame` at each step boundary. A skipped node emits a single skipped frame. An application exception produces an error frame. If all receivers skip it, another frame marks the error unconsumed. Before execution, `outputs` is null. Afterward the frame contains validated outputs, including native PHP objects. `inspect()` returns scalar previews. Keep object references inside the process. A host can wait in the callback to pause before the next node. Each invocation gets fresh runtime values.

## JSON documents and typed mapping

`JsonDecode` parses a string into a `Maduser\Aldente\Graph\JsonDocument`. A snapshot preserves arrays, objects and null. Integers outside the PHP integer range become strings. Use `JsonExtract` to select a subtree by JSON Pointer. For example, `/0/name` reads the first row's name. Escape a slash as `~1` and a tilde as `~0`. An empty pointer selects the root. Missing paths and malformed JSON throw `InvalidJson` and can use `onError`. The `value` socket carries a new document. The `text` socket returns an unquoted string or the JSON encoding of other values.

`JsonEncode` accepts a scalar, a document, a Collect list or an object implementing `JsonSerializable`. Review every field returned by `jsonSerialize()`. Encoding an ordinary string produces a quoted JSON string. To pretty-print existing JSON, decode and then encode with `pretty` enabled.

For a domain mapper, declare `new Input('document', JsonDocument::class)` and `new Output('person', Person::class)`. Validate the selected values in the node before invoking the host's constructor. For a Person that takes a nonempty name, its execute method could be

```php
public function execute(ExecutionContextInterface $context): array
{
    $document = $context->getObject('document', JsonDocument::class);
    $name = $document->at('/name');
    if (! is_string($name) || trim($name) === '') {
        throw new InvalidJson('Expected a nonempty string at /name.');
    }

    return ['person' => new Person($name)];
}
```

Import `Maduser\Aldente\Graph\Exceptions\InvalidJson`. Any receiver accepting an interface implemented by Person can now consume this result. Keep the mapping in the host so JSON never chooses which PHP class to instantiate.
