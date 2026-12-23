<?php

declare(strict_types=1);

namespace Werft\Laravel\Nodes;

use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\Input;
use Werft\Graph\NodeSchema;

final readonly class SavePng extends SaveFile
{
    public static function getSchema(): NodeSchema
    {
        return self::schema('save_png', 'Save PNG', 'png', new Input('image', \GdImage::class), true);
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['path' => $this->writer->png($context, $context->getObject('image', \GdImage::class))];
    }
}
