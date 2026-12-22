# Werft Graph PHP

The host registers trusted classes and resolves their constructors. Run `composer install` and `composer check`.

## Authoring a node

```php
<?php

declare(strict_types=1);

use Werft\Graph\{ExecutionContextInterface, Input, NodeInterface, NodeResult, NodeResultInterface, NodeSchema, NodeSchemaInterface, Output};
use Werft\Graph\UI\{Dropdown, Group, Knob, Row, Slider};

final class RepeatText implements NodeInterface
{
    public static function getSchema(): NodeSchemaInterface
    {
        return NodeSchema::create(
            id: 'repeat_text',
            name: 'Repeat text',
            category: 'Text',
            inputs: [new Input('text', 'string')],
            controls: [self::settings()],
            outputs: [new Output('message', 'string'), new Output('length', 'int')],
            version: 1,
        );
    }

    private static function settings(): Group
    {
        return new Group('Settings', [
            new Row([
                new Slider('copies', min: 1, max: 10, step: 1, default: 2, connectable: true),
                new Knob('spacing', min: 0, max: 5, step: 1, default: 1),
            ]),
            new Dropdown('mode', ['keep' => 'Original', 'upper' => 'Uppercase'], 'keep'),
        ]);
    }

    public function execute(
        string $text,
        int $copies,
        int $spacing,
        string $mode,
        ExecutionContextInterface $context,
    ): NodeResultInterface {
        $part = $mode === 'upper' ? mb_strtoupper($text) : $text;
        $message = implode(str_repeat(' ', $spacing), array_fill(0, $copies, $part));

        return NodeResult::create(['message' => $message, 'length' => mb_strlen($message)]);
    }
}
```

Use a pure static schema. Shared factories in Composer-autoloaded classes can return the same immutable controls, rows or groups to many schemas. Groups accept `collapsed: true`. Other elements include TextInput, Toggle, NumberInput and Separator. Every field takes a name and optional label. Use stable dropdown keys mapped to display labels. Use consistent integers or floats for range endpoints, step and default. The step must divide the range. Text controls and option keys are limited to 120 UTF-16 units. A connectable field supplies its stored value until wired.

The catalog key combines the snake_case ID with the positive version, e.g. `repeat_text_v1`. NodeInterface declares getSchema. Each execute method has its own signature, checked at registration. Use required non-nullable named arguments matching every control and input. The optional injected parameter must be named `$context` and typed ExecutionContextInterface. Its nodeId() includes the expanded instance path. isConnected('copies') reports whether an input is wired. Return exactly the declared output names and types.

Sockets take string, bool, int (JavaScript safe integer), finite float, or autoloadable PHP class/interface names. Use `new Output('person', Person::class)` and `new Input('user', UserInterface::class)` when Person implements UserInterface. Values travel natively within one synchronous run. Fanout shares object identity. Treat shared objects as immutable. Workflow JSON contains graph structure and scalar controls only. Terminal objects display their declared type. To expose a safe summary use `NodeResult::create(['person' => $person], previews: ['person' => $publicName])`.

## Validation and execution

Compiler validates format 1, composition bindings, cycles, assignability, control overrides and ranges. Drafts may have unplugged sockets. Runner checks all required connections before resolving handlers, checks every returned value and validates wired controls before invoking the receiver. Nodes enforce domain rules and permissions. A late failure cannot roll back earlier side effects. Terminal results are keyed by expanded node path and output name. Each node runs once per run.

Limits are 500 expanded nodes, 256 KiB of workflow JSON and 4 MiB of cumulative string outputs and previews. Object memory and execution time remain the host's responsibility.
