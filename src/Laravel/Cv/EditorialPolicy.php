<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Cv;

use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Graph\PdfDocument;
use Maduser\Aldente\Laravel\Ai\Fields;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;

final readonly class EditorialPolicy
{
    public function __construct(
        public int $minimum,
        public int $maximum,
        public bool $keepProjects,
        public bool $keepHistory,
        public bool $fixedLayout,
        public ?PdfDocument $reference,
    ) {
        if ($minimum < 1 || $minimum > $maximum) {
            throw new InvalidEdition('Set minimum pages between one and the maximum.');
        }
    }

    public function fields(): Fields
    {
        $fields = ['profile' => 'string', 'projects' => 'string[]'];
        if (! $this->keepHistory) {
            $fields['employment'] = 'string[]';
        }
        if (! $this->fixedLayout) {
            $fields += ['font' => 'int', 'margin' => 'int'];
        }

        return new Fields(JsonDocument::fromValue($fields)->encode());
    }

    public function instructions(): string
    {
        return implode(' ', [
            "Aim for {$this->minimum}–{$this->maximum} pages. Use the space for relevant evidence.",
            'Select one profile. Rank projects within each group by direct evidence for the vacancy. Use at most one variant per project.',
            $this->keepProjects ? 'All projects are required. List the strongest first. Unranked projects follow in source order with their original wording.' : 'List only projects to include, at least one.',
            $this->keepHistory ? 'All employment is retained in source order.' : 'Choose employment IDs, keeping recent roles and avoiding gaps.',
            $this->fixedLayout ? 'Layout is locked at 10 pt and 43 pt margins.' : 'Use integer font 10–12 pt and margin 32–60 pt. Start at 11 and 43.',
        ]);
    }

    public function accepts(int $pages): bool
    {
        return $pages >= $this->minimum && $pages <= $this->maximum;
    }
}
