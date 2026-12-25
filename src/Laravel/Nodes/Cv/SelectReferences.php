<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Cv;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\Conversation;
use Maduser\Aldente\Laravel\Cv;
use Maduser\Aldente\UI;

final readonly class SelectReferences implements G\NodeInterface
{
    public function __construct(private Cv\Editor $editor) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'cv_select', name: 'CV · Select references', category: 'CV',
            inputs: [new G\Input('chat', Conversation::class), new G\Input('source', Cv\SourceBook::class)],
            controls: [new UI\NumberInput('pages', 1, 8, 1, 2, 'Maximum pages')],
            outputs: [new G\Output('draft', Cv\Draft::class), G\JsonDocument::output('trace')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $book = $context->getObject('source', Cv\SourceBook::class);
        $pages = $context->getInt('pages');
        $turn = $this->editor->plan($book, $context->getObject('chat', Conversation::class), $pages);

        return ['draft' => new Cv\Draft($book, $turn->conversation, new Cv\Selection($book, $turn->result), $pages), 'trace' => $turn->trace];
    }
}
