<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Cv;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Cv;

final readonly class Review implements G\NodeInterface
{
    public function __construct(private Cv\Editor $editor) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'cv_review', name: 'CV · Review and revise', category: 'CV',
            inputs: [new G\Input('copy', Cv\ReviewCopy::class)],
            outputs: [
                new G\Output('next', Cv\Draft::class),
                new G\Output('done', 'bool'),
                new G\Output('report', 'string'),
            ],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $copy = $context->getObject('copy', Cv\ReviewCopy::class);
        $review = $this->editor->review($copy);
        $next = $this->editor->revise($copy, $review);

        return [
            'next' => $next,
            'done' => $next->approved !== null,
            'report' => G\JsonDocument::fromValue([
                'pages' => $copy->proof->pages,
                'selection' => G\JsonDocument::parse($copy->draft->selection->key()),
                'review' => $review->trace,
                'revision' => $next->revisionTrace,
            ])->encode(true),
        ];
    }
}
