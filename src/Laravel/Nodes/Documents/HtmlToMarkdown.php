<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Documents\Sources;

final readonly class HtmlToMarkdown implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'html_markdown', name: 'HTML to Markdown', category: 'Documents',
            inputs: [new G\Input('html', 'string')],
            outputs: [new G\Output('text', 'string')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['text' => Sources::markdown($context->getString('html'))];
    }
}
