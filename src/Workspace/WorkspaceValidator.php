<?php

declare(strict_types=1);

namespace Werft\Laravel\Workspace;

use Opis\JsonSchema\Validator;
use stdClass;
use Werft\Graph\Compilation\Compiler;
use Werft\Graph\Validation\InvalidGraph;
use Werft\Graph\Validation\TextLength;

final readonly class WorkspaceValidator
{
    public function __construct(private Compiler $compiler) {}

    public function check(mixed $space, ?stdClass $old): void
    {
        $schema = json_decode(file_get_contents(__DIR__.'/../../workspace.schema.json'), false, 64, JSON_THROW_ON_ERROR);
        if (! (new Validator)->validate($space, $schema)->isValid()) {
            throw new InvalidGraph('Invalid workspace record');
        }
        $ids = $names = [];
        foreach ($space->files as $file) {
            $name = mb_strtolower($file->name);
            if (isset($ids[$file->id]) || isset($names[$name]) || trim($name) !== $name || TextLength::utf16($file->name) > 80 || preg_match('~[\\\\/\x00-\x1f]|^\.+$~', $name)) {
                throw new InvalidGraph('Duplicate or invalid workflow');
            }
            $ids[$file->id] = $names[$name] = true;
            if (! $file->saved && ! $file->draft) {
                throw new InvalidGraph('Missing workflow');
            }
            if ($file->draft && ! in_array($file->id, $space->open, true)) {
                throw new InvalidGraph('Closed draft');
            }
            if ($file->draft) {
                $this->compiler->compile($file->draft);
            }
            if ($file->saved) {
                $this->compiler->compile($file->saved);
            }
        }
        if (array_diff($space->open, array_keys($ids)) || ! in_array($space->active, $space->open, true)) {
            throw new InvalidGraph('Invalid workflow tabs');
        }
        $prior = $old->releases ?? [];
        if (count($prior) > count($space->releases)) {
            throw new InvalidGraph('Cannot remove publications');
        }
        $entries = $history = $titles = [];
        foreach ($space->releases as $i => $release) {
            if (isset($prior[$i]) && json_encode($prior[$i]) !== json_encode($release)) {
                throw new InvalidGraph('Cannot overwrite publications');
            }
            $this->compiler->compile($release->bundle);
            $definitions = array_column($release->bundle->definitions, null, 'id');
            $entry = $definitions[$release->entry] ?? null;
            $link = $entry->publication ?? null;
            if (! $link || isset($entries[$release->entry]) || $release->bundle->root->nodes || trim($release->category) === '' || TextLength::utf16($release->description) > 500 || TextLength::utf16($release->category) > 48) {
                throw new InvalidGraph('Invalid release');
            }
            $this->consume($definitions, $entry);
            if ($definitions) {
                throw new InvalidGraph('Unreachable release definition');
            }
            $entries[$release->entry] = true;
            $name = mb_strtolower($entry->name);
            $last = $history[$link->family] ?? null;
            if (($titles[$name] ?? $link->family) !== $link->family || ($last->name ?? $entry->name) !== $entry->name || ($last?->publication->version ?? 0) + 1 !== $link->version) {
                throw new InvalidGraph('Invalid version history');
            }
            $history[$link->family] = $entry;
            $titles[$name] = $link->family;
        }
    }

    /** @param array<string,stdClass> $definitions */
    private function consume(array &$definitions, stdClass $entry): void
    {
        unset($definitions[$entry->id]);
        foreach ($entry->graph->nodes as $node) {
            if (isset($definitions[$node->type])) {
                $this->consume($definitions, $definitions[$node->type]);
            }
        }
    }
}
