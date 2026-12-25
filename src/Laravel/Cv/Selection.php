<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Cv;

use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;

final readonly class Selection
{
    public const FIELDS = '{"profile":"string","projects":"string[]","employment":"string[]","font":"int","margin":"int"}';

    public string $profile;

    /** @var list<string> */
    public array $projects;

    /** @var list<string> */
    public array $employment;

    public int $font;

    public int $margin;

    public JsonDocument $edition;

    public function __construct(SourceBook $book, JsonDocument $proposal)
    {
        $profile = $proposal->at('/profile');
        $ids = $proposal->at('/projects');
        $jobs = $proposal->at('/employment');
        if (! is_array($jobs) || ! array_is_list($jobs)) {
            throw new InvalidEdition('Use an employment list.');
        }
        foreach ($jobs as $job) {
            if (! is_string($job)) {
                throw new InvalidEdition('Use employment IDs.');
            }
        }
        $this->employment = $jobs;
        $font = $proposal->at('/font');
        $margin = $proposal->at('/margin');
        if (! is_string($profile) || ! is_array($ids) || ! array_is_list($ids) || ! is_int($font) || $font < 10 || $font > 12 || ! is_int($margin) || $margin < 32 || $margin > 60) {
            throw new InvalidEdition('Use source IDs, 10–12 pt type and 32–60 pt margins.');
        }
        foreach ($ids as $id) {
            if (! is_string($id)) {
                throw new InvalidEdition('Expected a project ID.');
            }
        }
        $this->profile = $profile;
        $this->projects = $ids;
        $this->font = $font;
        $this->margin = $margin;
        $this->edition = $book->select($profile, $ids, $jobs);
    }

    public function key(): string
    {
        return JsonDocument::fromValue(['profile' => $this->profile, 'projects' => $this->projects, 'employment' => $this->employment, 'font' => $this->font, 'margin' => $this->margin])->encode();
    }
}
