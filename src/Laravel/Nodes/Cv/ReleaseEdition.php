<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Cv;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\Conversation;
use Maduser\Aldente\Laravel\Cv;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;

final readonly class ReleaseEdition implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'cv_release', name: 'CV · Reviewed edition', category: 'CV',
            inputs: [new G\Input('draft', Cv\Draft::class)],
            outputs: [
                G\PdfDocument::output(),
                G\JsonDocument::output('document'),
                new G\Output('edition', \ArrayObject::class),
                new G\Output('report', 'string'),
                new G\Output('conversation', Conversation::class),
            ],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $draft = $context->getObject('draft', Cv\Draft::class);
        if (! $draft->approved) {
            throw new InvalidEdition('Pass the draft through layout review first.');
        }
        $data = json_decode($draft->selection->edition->encode(), true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new InvalidEdition('Expected a CV object.');
        }

        return [
            'pdf' => $draft->approved->pdf,
            'document' => $draft->selection->edition,
            'edition' => new \ArrayObject($data),
            'report' => $draft->report(),
            'conversation' => $draft->conversation,
        ];
    }
}
