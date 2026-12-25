<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Maduser\Aldente\Graph\Nodes\Flow\RepeatUntil;
use Maduser\Aldente\Laravel\Nodes\Ai;
use Maduser\Aldente\Laravel\Nodes\Cv;
use Maduser\Aldente\Laravel\Nodes\Documents;

/** Hosts explicitly opt in to each capability. */
final class WorkflowNodes
{
    public const AGENTS = [
        Ai\AiModel::class, Ai\PromptTemplate::class, Ai\StructuredOutput::class,
        Ai\StartConversation::class, Ai\Agent::class, Ai\Attach::class, Ai\Tool::class,
        Ai\Embeddings::class, Ai\SemanticSearch::class, RepeatUntil::class,
    ];

    public const DOCUMENTS = [
        Documents\ReadText::class, Documents\ReadImage::class, Documents\HttpGet::class,
        Documents\ReadPdf::class, Documents\PdfText::class, Documents\PdfPages::class,
        Documents\PdfAttachment::class, Documents\Documents::class, Documents\FetchWebpage::class,
        Documents\HtmlToMarkdown::class, Documents\YamlDecode::class, Documents\YamlEncode::class,
    ];

    public const CV = [Cv\Master::class, Cv\SelectReferences::class, Cv\RenderProof::class, Cv\PrepareEdition::class, Cv\MeasureProof::class, Cv\Review::class, Cv\ReleaseEdition::class];
}
