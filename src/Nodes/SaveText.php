<?php

declare(strict_types=1);

namespace Werft\Laravel\Nodes;

use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\Input;
use Werft\Graph\NodeSchema;

final readonly class SaveText extends SaveFile
{
    public static function getSchema(): NodeSchema
    {
        return self::schema('save_text', 'Save Text', 'txt', new Input('text', 'string'), false);
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['path' => $this->writer->text($context, $context->getString('text'))];
    }
}
