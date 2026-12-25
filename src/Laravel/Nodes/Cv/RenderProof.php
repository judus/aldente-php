<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Cv;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Cv;

final readonly class RenderProof implements G\NodeInterface
{
    public function __construct(private Cv\Renderer $renderer) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'cv_proof', name: 'CV · Render proof', category: 'CV',
            inputs: [new G\Input('draft', Cv\Draft::class)],
            outputs: [new G\Output('copy', Cv\ReviewCopy::class)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $draft = $context->getObject('draft', Cv\Draft::class);

        return ['copy' => new Cv\ReviewCopy($draft, $this->renderer->render($draft->book, $draft->selection))];
    }
}
