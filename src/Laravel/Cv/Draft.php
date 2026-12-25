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
    public function __construct(public SourceBook $book, public Conversation $conversation, public Selection $selection, public EditorialPolicy $policy, public array $attempts = [], public ?Proof $approved = null, public array $recommendations = [], public ?JsonDocument $revisionTrace = null, public ?string $feedback = null) {}

    public function report(): string
    {
        return JsonDocument::fromValue([
            'review' => $this->feedback,
            'profileSections' => $this->book->sections,
            'projects' => array_map(fn (string $id): string => $this->book->choices[$id]['name'], $this->selection->projects),
            'employmentCount' => count($this->selection->employment),
            'omittedRoles' => array_values(array_diff(array_keys($this->book->jobs), $this->selection->employment)),
            'selection' => JsonDocument::parse($this->selection->key()),
            'pages' => $this->approved?->pages,
            'omittedVariants' => array_values(array_diff(array_keys($this->book->choices), $this->selection->projects)),
            'passes' => count($this->attempts),
            'recommendationsOnly' => $this->recommendations,
        ])->encode(true);
    }
}
