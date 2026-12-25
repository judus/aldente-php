<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Cv;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\Conversation;
use Maduser\Aldente\Laravel\Cv;
use Maduser\Aldente\Laravel\Documents\Sources;
use Maduser\Aldente\UI;

final readonly class SelectReferences implements G\NodeInterface
{
    public function __construct(private Cv\Editor $editor) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'cv_select', name: 'CV · Select references', category: 'CV',
            inputs: [new G\Input('chat', Conversation::class), new G\Input('source', Cv\SourceBook::class)],
            controls: [
                new UI\NumberInput('minimum', 1, 8, 1, 1, 'Minimum pages'),
                new UI\NumberInput('pages', 1, 8, 1, 2, 'Maximum pages'),
                new UI\Toggle('keepProjects', false, 'Keep every project'),
                new UI\Toggle('keepHistory', false, 'Keep full employment history'),
                new UI\Toggle('fixedLayout', false, 'Lock 10 pt · 43 pt margins'),
                new UI\LineInput('reference', '', 'Design reference PDF · optional', maxLength: 2048),
            ],
            outputs: [new G\Output('draft', Cv\Draft::class), G\JsonDocument::output('trace')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $book = $context->getObject('source', Cv\SourceBook::class);
        $path = $context->getString('reference');
        $policy = new Cv\EditorialPolicy(
            $context->getInt('minimum'), $context->getInt('pages'),
            $context->getBool('keepProjects'), $context->getBool('keepHistory'), $context->getBool('fixedLayout'),
            $path === '' ? null : new G\PdfDocument(Sources::file($path)),
        );
        $turn = $this->editor->plan($book, $context->getObject('chat', Conversation::class), $policy);

        return ['draft' => new Cv\Draft($book, $turn->conversation, new Cv\Selection($book, $turn->result, $policy), $policy), 'trace' => $turn->trace];
    }
}
