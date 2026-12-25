<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Cv;

use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;

final readonly class Selection
{
    public string $profile;

    /** @var list<string> */
    public array $projects;

    /** @var list<string> */
    public array $employment;

    public int $font;

    public int $margin;

    public JsonDocument $edition;

    public function __construct(SourceBook $book, JsonDocument $proposal, EditorialPolicy $policy)
    {
        $profile = $proposal->at('/profile');
        $ids = $proposal->at('/projects');
        $jobs = $policy->selectsEmployment($book) ? $proposal->at('/employment') : array_keys($book->jobs);
        if (! is_array($jobs) || ! array_is_list($jobs)) {
            throw new InvalidEdition('Use an employment list.');
        }
        foreach ($jobs as $job) {
            if (! is_string($job)) {
                throw new InvalidEdition('Use employment IDs.');
            }
        }
        $this->employment = $jobs;
        $font = $policy->fixedLayout ? 10 : $proposal->at('/font');
        $margin = $policy->fixedLayout ? 43 : $proposal->at('/margin');
        if (! is_string($profile) || ! is_array($ids) || ! array_is_list($ids) || ! is_int($font) || $font < 10 || $font > 12 || ! is_int($margin) || $margin < 32 || $margin > 60) {
            throw new InvalidEdition('Use source IDs, 10–12 pt type and 32–60 pt margins.');
        }
        foreach ($ids as $id) {
            if (! is_string($id)) {
                throw new InvalidEdition('Expected a project ID.');
            }
        }
        if ($policy->keepProjects) {
            $ids = $book->completeRanking($ids);
        }
        $this->profile = $profile;
        $this->projects = $ids;
        $this->font = $font;
        $this->margin = $margin;
        $this->edition = $book->select($profile, $ids, $jobs);
    }

    /** @return \ArrayObject<array-key,mixed> */
    public function editionData(): \ArrayObject
    {
        $data = json_decode($this->edition->encode(), true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($data)) {
            throw new InvalidEdition('Expected a CV object.');
        }

        return new \ArrayObject($data);
    }

    public function key(): string
    {
        return JsonDocument::fromValue(['profile' => $this->profile, 'projects' => $this->projects, 'employment' => $this->employment, 'font' => $this->font, 'margin' => $this->margin])->encode();
    }
}
