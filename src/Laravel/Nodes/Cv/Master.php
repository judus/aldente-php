<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Cv;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Cv;
use Maduser\Aldente\UI;

final readonly class Master implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'cv_master', name: 'CV · Source library', category: 'CV',
            inputs: [new G\Input('document', G\JsonDocument::class)],
            controls: [new UI\TextInput('sections', '', 'Profile sections · JSON, blank for all', true, 1024)],
            outputs: [new G\Output('source', Cv\SourceBook::class)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['source' => new Cv\SourceBook($context->getObject('document', G\JsonDocument::class), $context->getString('sections'))];
    }
}
