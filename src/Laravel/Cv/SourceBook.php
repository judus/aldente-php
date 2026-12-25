<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Cv;

use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;
use stdClass;

/** Immutable source. Only references, never generated copy, cross the editorial boundary. */
final readonly class SourceBook
{
    /** @var array<string,list<string>> */
    public array $profiles;

    /** @var array<string,array{group:string,index:int,name:string,text:string}> */
    public array $choices;

    public string $name;

    public string $title;

    public string $contact;

    /** @var array<string,array{role:string,details:string,lines:list<string>}> */
    public array $jobs;

    /** @var non-empty-list<ProfileSection> */
    public array $sections;

    public function __construct(private JsonDocument $master, string $sections)
    {
        $data = $master->jsonSerialize();
        if (! $data instanceof stdClass || ($data->schema_version ?? null) !== 6 || ($data->document_type ?? null) !== 'CV') {
            throw new InvalidEdition('Provide a schema 6 CV master.');
        }
        if (! ($data->person ?? null) instanceof stdClass || ! ($data->person->contact ?? null) instanceof stdClass || ! ($data->projects ?? null) instanceof stdClass) {
            throw new InvalidEdition('Provide person, contact and projects.');
        }
        $this->sections = ProfileSection::ordered($data, $sections);
        $this->name = self::text($data->person->name ?? null);
        $this->title = self::text($data->person->title ?? null);
        $this->contact = self::text($data->person->contact->email ?? null);
        $profiles = [];
        $variants = self::items($data->profile_variants ?? []);
        foreach ([$data->experience_and_focus ?? null, ...$variants] as $index => $lines) {
            $profiles['profile-'.$index] = self::lines($lines);
        }
        $this->profiles = $profiles;
        $choices = [];
        foreach (['personal', 'professional'] as $group) {
            foreach (self::items($data->projects->$group ?? null) as $index => $project) {
                if (! $project instanceof stdClass) {
                    throw new InvalidEdition('Expected a project.');
                }
                $name = self::text($project->name ?? null);
                $variants = self::items($project->variants ?? []);
                foreach ([$project->description ?? null, ...$variants] as $variant => $description) {
                    $text = self::text($description);
                    $choices["$group-$index-$variant"] = compact('group', 'index', 'name', 'text');
                }
            }
        }
        if (! $choices) {
            throw new InvalidEdition('Add at least one project to the master.');
        }
        $this->choices = $choices;
        $jobs = [];
        foreach (self::items($data->employment_history ?? []) as $id => $job) {
            if (! $job instanceof stdClass) {
                throw new InvalidEdition('Expected an employment record.');
            }
            $details = [self::text($job->employer ?? null), self::text($job->from ?? null)];
            if (isset($job->to)) {
                $details[] = self::text($job->to);
            }
            $jobs["job-$id"] = ['details' => implode('  /  ', $details), 'role' => self::text($job->role ?? null), 'lines' => self::lines($job->responsibilities ?? null)];
        }
        $this->jobs = $jobs;
    }

    /** @return list<mixed> */
    private static function items(mixed $items): array
    {
        if (! is_array($items) || ! array_is_list($items)) {
            throw new InvalidEdition('Expected a source list.');
        }

        return $items;
    }

    /** @return list<string> */
    private static function lines(mixed $items): array
    {
        $lines = array_map(self::text(...), self::items($items));
        if (! $lines) {
            throw new InvalidEdition('Supply at least one source line.');
        }

        return $lines;
    }

    private static function text(mixed $text): string
    {
        if (! is_string($text) || trim($text) === '') {
            throw new InvalidEdition('Missing required source text.');
        }

        return $text;
    }

    public function catalogue(): JsonDocument
    {
        $data = (array) $this->master->jsonSerialize();
        $fixed = array_intersect_key($data, array_flip(['language', 'page_order']));
        $fixed['profile_sections'] = $this->sections;
        foreach ($this->sections as $section) {
            if ($section !== ProfileSection::Intro) {
                $fixed[$section->field()] = $data[$section->field()];
            }
        }
        $fixed['title'] = $this->title;

        return JsonDocument::fromValue(['fixed' => $fixed, 'profiles' => $this->profiles, 'projects' => $this->choices, 'employment' => $this->jobs, 'projectDetails' => $data['projects']]);
    }

    /** @param list<string> $ranked
     * @return list<string>
     */
    public function completeRanking(array $ranked): array
    {
        $remaining = [];
        foreach ($this->choices as $id => $entry) {
            $remaining[$entry['group']][$entry['index']] ??= $id;
        }
        foreach ($ranked as $id) {
            $entry = $this->choices[$id] ?? throw new InvalidEdition('Unknown project reference. Select a project ID from the source catalogue.');
            unset($remaining[$entry['group']][$entry['index']]);
        }
        foreach ($remaining as $group) {
            foreach ($group as $id) {
                $ranked[] = $id;
            }
        }

        return $ranked;
    }

    /** @param list<string> $ids
     * @param list<string> $jobs */
    public function select(string $profile, array $ids, array $jobs): JsonDocument
    {
        if (! isset($this->profiles[$profile]) || ! $ids) {
            throw new InvalidEdition('Select a known profile and at least one project.');
        }
        $data = json_decode($this->master->encode(), true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($data) || ! is_array($data['projects'] ?? null)) {
            throw new InvalidEdition('Expected source projects.');
        }
        $picked = ['professional' => [], 'personal' => []];
        $used = [];
        foreach ($ids as $id) {
            $entry = $this->choices[$id] ?? throw new InvalidEdition('Unknown project reference. Select a project ID from the source catalogue.');
            $group = $entry['group'];
            $index = $entry['index'];
            if (isset($used[$group][$index])) {
                throw new InvalidEdition('Select only one wording for each project.');
            }
            $used[$group][$index] = true;
            $row = self::items($data['projects'][$group] ?? null)[$index] ?? null;
            if (! is_array($row)) {
                throw new InvalidEdition('Missing project.');
            }
            unset($row['variants']);
            $row['description'] = $entry['text'];
            $picked[$group][] = $row;
        }
        $data['profile_sections'] = $this->sections;
        $data['experience_and_focus'] = $this->profiles[$profile];
        foreach (ProfileSection::cases() as $section) {
            if (! in_array($section, $this->sections, true)) {
                unset($data[$section->field()]);
            }
        }
        unset($data['profile_variants']);
        $data['projects'] = $picked;
        $employment = self::items($data['employment_history'] ?? []);
        $data['employment_history'] = [];
        if (count($jobs) !== count(array_unique($jobs)) || array_diff($jobs, array_keys($this->jobs))) {
            throw new InvalidEdition('Unknown or repeated employment ID.');
        }
        foreach ($employment as $id => $record) {
            if (in_array("job-$id", $jobs, true)) {
                $data['employment_history'][] = $record;
            }
        }

        return JsonDocument::fromValue($data);
    }
}
