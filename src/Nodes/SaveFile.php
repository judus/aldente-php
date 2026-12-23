<?php

declare(strict_types=1);

namespace Werft\Laravel\Nodes;

use Werft\Graph\Input;
use Werft\Graph\NodeInterface;
use Werft\Graph\NodeSchema;
use Werft\Graph\Output;
use Werft\Graph\UI\Dropdown;
use Werft\Graph\UI\LineInput;
use Werft\Laravel\Results\ResultWriter;

abstract readonly class SaveFile implements NodeInterface
{
    final public function __construct(protected ResultWriter $writer) {}

    protected static function schema(string $id, Input $input, bool $embed): NodeSchema
    {
        $modes = ['off' => 'Off', 'sidecar' => 'JSON sidecar'];
        if ($embed) {
            $modes['embedded'] = 'Embed in PNG';
        }

        return NodeSchema::create($id, name: $embed ? 'Save PNG' : 'Save Text', category: 'Results', inputs: [$input], controls: [
            new LineInput('filename', default: $embed ? '<UUID>.png' : '<UUID>.txt'), new Dropdown('workflow', $modes, 'off', 'Workflow'),
        ], outputs: [new Output('path', 'string')]);
    }
}
