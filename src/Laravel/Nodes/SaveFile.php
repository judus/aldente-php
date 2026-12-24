<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes;

use DateTimeInterface;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Graph\Input;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\Output;
use Maduser\Aldente\Laravel\Results\ResultPath;
use Maduser\Aldente\Laravel\Results\ResultWriter;
use Maduser\Aldente\UI\Dropdown;
use Maduser\Aldente\UI\LineInput;

abstract readonly class SaveFile implements NodeInterface
{
    final public function __construct(protected ResultWriter $writer) {}

    protected const string REQUIRED_SUFFIX = '';

    final public static function target(string $pattern, DateTimeInterface $time, string $uuid): string
    {
        $target = ResultPath::render($pattern, $time, $uuid);
        if (! str_ends_with(strtolower($target), static::REQUIRED_SUFFIX)) {
            throw new InvalidGraph('The result filename must end in '.static::REQUIRED_SUFFIX);
        }

        return $target;
    }

    protected static function schema(string $id, string $name, string $extension, Input $input, bool $embed = false): NodeSchema
    {
        $modes = ['off' => 'Off', 'sidecar' => 'JSON sidecar'];
        if ($embed) {
            $modes['embedded'] = 'Embed in PNG';
        }

        return NodeSchema::create($id, name: $name, category: 'Results', inputs: [$input], controls: [
            new LineInput('filename', default: '<UUID>.'.$extension), new Dropdown('workflow', $modes, 'off', 'Workflow'),
        ], outputs: [new Output('path', 'string')]);
    }
}
