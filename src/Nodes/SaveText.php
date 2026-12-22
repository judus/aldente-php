<?php

declare(strict_types=1);

namespace Werft\Laravel\Nodes;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\Input;
use Werft\Graph\NodeInterface;
use Werft\Graph\NodeSchema;
use Werft\Graph\Output;
use Werft\Laravel\Exceptions\ResultStorageException;

final class SaveText implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create('save_text', category: 'Results', inputs: [new Input('text', 'string')], outputs: [new Output('path', 'string')]);
    }

    public function execute(ExecutionContextInterface $context): array
    {
        $path = 'werft/results/'.Str::uuid().'.txt';
        if (! Storage::disk('local')->put($path, $context->getString('text'), 'private')) {
            throw new ResultStorageException('Unable to save text');
        }

        return ['path' => $path];
    }
}
