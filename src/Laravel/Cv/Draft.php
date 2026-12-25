<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Cv;

use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Laravel\Ai\Conversation;

final readonly class Draft
{
    /** @param list<string> $attempts
     * @param  list<string>  $recommendations
     */
    public function __construct(public SourceBook $book, public Conversation $conversation, public Selection $selection, public int $target, public array $attempts = [], public ?Proof $approved = null, public array $recommendations = [], public ?JsonDocument $revisionTrace = null) {}

    public function report(): string
    {
        return JsonDocument::fromValue([
            'selection' => JsonDocument::parse($this->selection->key()),
            'pages' => $this->approved?->pages,
            'omittedVariants' => array_values(array_diff(array_keys($this->book->choices), $this->selection->projects)),
            'passes' => count($this->attempts),
            'recommendationsOnly' => $this->recommendations,
        ])->encode(true);
    }
}
