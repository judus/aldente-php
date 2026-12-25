<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Cv;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Cv;

final readonly class PrepareEdition implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'cv_prepare', name: 'CV · Prepare edition', category: 'CV',
            inputs: [new G\Input('draft', Cv\Draft::class)],
            outputs: [
                new G\Output('state', Cv\Draft::class),
                new G\Output('edition', \ArrayObject::class),
                new G\Output('font', 'int'),
                new G\Output('margin', 'int'),
            ],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $draft = $context->getObject('draft', Cv\Draft::class);
        $selection = $draft->selection;

        return [
            'state' => $draft,
            'edition' => $selection->editionData(),
            'font' => $selection->font,
            'margin' => $selection->margin,
        ];
    }
}
