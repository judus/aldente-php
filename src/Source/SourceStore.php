<?php

declare(strict_types=1);

namespace Werft\Laravel\Source;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Werft\Graph\Catalog\Operation;
use Werft\Graph\Catalog\Registry;

final class SourceStore
{
    /** @var array<string,NodeSource> */
    private array $files = [];

    public function __construct(private readonly ?string $directory) {}

    public function canEdit(): bool
    {
        return $this->directory !== null && Gate::has('werft.editSource') && Gate::allows('werft.editSource');
    }

    public function registry(): Registry
    {
        $registry = new Registry(config('werft.nodes'));
        $this->files = [];
        if ($this->directory === null || ! is_dir($this->directory)) {
            return $registry;
        }
        foreach (File::files($this->root()) as $path) {
            if ($path->getExtension() !== 'php') {
                continue;
            }
            $file = $this->read($path->getBasename('.php'));
            $class = $file->declaration();
            require_once $this->path($file->name);
            $op = Operation::describe($class);
            $registry->register($op);
            $this->files[$op->class] = $file;
        }

        return $registry;
    }

    public function sourceName(string $class): ?string
    {
        return $this->files[$class]->name ?? null;
    }

    private function root(): string
    {
        $path = $this->directory;
        if (! $path || is_link($path) || realpath($path) !== $path || str_starts_with($path.'/', public_path().'/')) {
            throw new LogicException('Configure an absolute, private Werft source directory outside public/.');
        }

        return $path;
    }

    private function path(string $name): string
    {
        if (! preg_match('/^[A-Z][A-Za-z0-9]{0,55}$/D', $name)) {
            abort(404);
        }
        $path = $this->root().'/'.$name.'.php';
        if (is_link($path)) {
            abort(403);
        }

        return $path;
    }

    public function read(string $name): NodeSource
    {
        if (! $this->directory || ! is_dir($this->directory)) {
            abort(404);
        }
        $path = $this->path($name);
        abort_unless(is_file($path), 404);

        return new NodeSource($name, File::get($path));
    }

    /** @return array{type:string,spec:array<string,mixed>} */
    public function save(NodeSource $file, ?string $revision): array
    {
        if (! $this->directory) {
            abort(403);
        }
        File::ensureDirectoryExists($this->directory, 0750);
        $path = $this->path($file->name);
        $lock = fopen($this->root().'/.werft.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            throw new \RuntimeException('Cannot lock source directory');
        }
        try {
            clearstatcache();
            $previous = is_file($path) ? $this->read($file->name) : null;
            if ($previous && $revision === null) {
                abort(409, 'A node with this class name already exists. Choose another name.');
            }
            abort_if($previous?->revision() !== $revision, 409, 'The file changed on disk. Reload it before saving.');
            $candidate = $file->inspect();
            $registry = $this->registry();
            $existing = $registry->get($candidate['type']);
            if ($previous && $existing?->class !== $previous->declaration()) {
                throw new LogicException('Keep the node ID and version when editing a file.');
            }
            if (! $previous) {
                foreach ($this->files as $other) {
                    if (strcasecmp($other->name, $file->name) === 0) {
                        abort(409, 'This class name already exists.');
                    }
                }
                if ($existing) {
                    throw new LogicException('Duplicate node ID.');
                }
            }
            File::replace($path, $file->source, 0640);
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($path, true);
            }

            return $candidate;
        } finally {
            fclose($lock);
        }
    }
}
