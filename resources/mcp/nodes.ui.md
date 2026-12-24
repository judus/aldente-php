# Reusable UI

Import Maduser\Aldente\UI. Pass elements to NodeSchema::create in the controls list.

    new UI\Group('Style', [
        new UI\Row([
            new UI\Slider('size', 1, 100, 1, 20),
            new UI\Knob('gain', 0.0, 1.0, 0.1, 0.5),
        ]),
        new UI\Dropdown('mode', ['raw' => 'Raw', 'clean' => 'Clean'], 'raw'),
        new UI\LineInput('title', default: 'Sample', connectable: true),
        new UI\ColorInput('accent', default: '#60D3FB'),
        new UI\TextInput('description', default: ''),
        new UI\Toggle('enabled', true),
    ])

A helper method can return a group. Keep field names unique. Ranges need consistent numeric types, ordered bounds, positive steps and aligned defaults. Set dropdowns to option keys. A connectable control adds an input socket automatically. Read title with getString('title') whether it came from a cable or the widget.

Pass `bottomPorts: ['send', 'index', 'count', 'return']` to `NodeSchema::create` to place standalone sockets along the bottom in that order. Each name must identify exactly one declared input or output. Keep connectable controls on their field rows. Inputs point up and outputs point down. Placement has no effect on execution.
