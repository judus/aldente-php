<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes;

use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\Input;
use Maduser\Aldente\Graph\NodeSchema;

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
