<?php

declare(strict_types=1);

namespace Werft\Laravel;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Werft\Graph\Operation;
use Werft\Graph\Registry;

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
            $op = $file->operation();
            $registry->register($op);
            $this->files[$op->class] = $file;
        }

        return $registry;
    }

    public function sourceName(string $class): ?string
    {
        return $this->files[$class]->name ?? null;
    }

    public function load(string $class): void
    {
        $file = $this->files[$class] ?? null;
        if (! $file || class_exists($class, false)) {
            return;
        }
        if ($this->read($file->name)->revision() !== $file->revision()) {
            abort(409, 'The node changed during execution.');
        }
        require_once $this->path($file->name);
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

    public function save(NodeSource $file, ?string $revision): Operation
    {
        $candidate = $file->operation();
        $file->lint();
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
            if ($previous) {
                $this->compatible($previous->operation(), $candidate);
            }
            $registry = $this->registry();
            if (! $previous) {
                foreach ($this->files as $existing) {
                    if (strcasecmp($existing->name, $file->name) === 0) {
                        abort(409, 'This class name already exists.');
                    }
                }
                $registry->register($candidate);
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

    private function compatible(Operation $old, Operation $new): void
    {
        if ($old->node->id !== $new->node->id || $old->output !== $new->output || $old->inputs != $new->inputs || array_diff_assoc(array_map('get_debug_type', $old->defaults), array_map('get_debug_type', $new->defaults))) {
            throw new LogicException('Keep the node ID, sockets and existing control types. Create a new node for breaking changes.');
        }
    }
}
