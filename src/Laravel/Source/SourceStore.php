<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Source;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Laravel\Exceptions\InvalidSource;
use Maduser\Aldente\Laravel\Exceptions\NodeInUse;
use Maduser\Aldente\Laravel\Exceptions\SourceConflict;
use Maduser\Aldente\Laravel\Exceptions\SourceStorageException;
use Maduser\Aldente\Laravel\Exceptions\StudioConfigurationException;

final class SourceStore
{
    /** @var array<string,NodeSource> */
    private array $files = [];

    /** @var array<string,string> */
    private array $loaded = [];

    public function __construct(private readonly ?string $directory) {}

    public function canEdit(): bool
    {
        return $this->directory !== null && Gate::has('aldente.editSource') && Gate::allows('aldente.editSource');
    }

    public function registry(): Registry
    {
        $configured = config('aldente.nodes');
        if (! is_array($configured) || ! array_is_list($configured)) {
            throw new StudioConfigurationException('aldente.nodes must be a list of node classes');
        }
        $classes = [];
        foreach ($configured as $class) {
            if (! is_string($class) || ! class_exists($class)) {
                throw new StudioConfigurationException('aldente.nodes contains an unknown class');
            }
            $classes[] = $class;
        }
        $registry = new Registry($classes);
        $this->files = [];
        if ($this->directory === null || ! is_dir($this->directory)) {
            return $registry;
        }
        foreach (File::files($this->root()) as $path) {
            if ($path->getExtension() !== 'php') {
                continue;
            }
            $file = $this->read($path->getBasename('.php'));
            $op = NodeSource::load($this->path($file->name), $file->declaration());
            $registry->register($op);
            $this->loaded[$file->name] = $file->revision();
            $this->files[$op->schema->type] = $file;
        }

        return $registry;
    }

    /** @return array<string,string> */
    public function sourceNames(): array
    {
        return array_map(fn (NodeSource $file) => $file->name, $this->files);
    }

    private function root(): string
    {
        $path = $this->directory;
        if (! $path || is_link($path) || realpath($path) !== $path || str_starts_with($path.'/', public_path().'/')) {
            throw new StudioConfigurationException('Configure an absolute, private AlDente source directory outside public/.');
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

        return $this->locked(LOCK_EX, function () use ($file, $revision): array {
            $path = $this->path($file->name);
            $candidate = $this->validate($file, $revision);
            File::replace($path, $file->source, 0640);
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($path, true);
            }

            return $candidate;
        });
    }

    /** @template T
     * @param  LOCK_SH|LOCK_EX  $mode
     * @param  callable():T  $action
     * @return T
     */
    private function locked(int $mode, callable $action): mixed
    {
        $lock = fopen($this->root().'/.aldente.lock', 'c');
        if ($lock === false) {
            throw new SourceStorageException('Cannot open source lock');
        }
        try {
            if (! flock($lock, $mode)) {
                throw new SourceStorageException('Cannot lock source directory');
            }

            return $action();
        } finally {
            fclose($lock);
        }
    }

    /** Pin validation to the file versions used by the compiler during a workspace write or enqueue.
     * @template T
     *
     * @param  callable():T  $action
     * @return T
     */
    public function withCatalog(callable $action): mixed
    {
        if (! $this->loaded || ! $this->canWriteDirectory()) {
            return $action();
        }

        return $this->locked(LOCK_SH, function () use ($action) {
            clearstatcache();
            foreach ($this->loaded as $name => $revision) {
                $path = $this->path($name);
                if (! is_file($path) || hash_file('sha256', $path) !== $revision) {
                    throw new InvalidGraph('Node source changed. Refresh the catalog and validate again.');
                }
            }

            return $action();
        });
    }

    private function canWriteDirectory(): bool
    {
        return $this->directory !== null && is_dir($this->directory) && is_writable($this->directory);
    }

    /** @return array{type:string,spec:array<string,mixed>} */
    public function validate(NodeSource $file, ?string $revision): array
    {
        if (! $this->directory) {
            abort(403);
        }
        $path = is_dir($this->directory) ? $this->path($file->name) : null;
        clearstatcache();
        $previous = $path !== null && is_file($path) ? $this->read($file->name) : null;
        if ($previous && $revision === null) {
            throw new SourceConflict('A node with this class name already exists. Choose another name.');
        }
        if ($previous?->revision() !== $revision) {
            throw new SourceConflict('The file changed on disk. Reload it before saving.');
        }
        $candidate = $file->inspect();
        $registry = $this->registry();
        $existing = $registry->get($candidate['type']);
        if ($previous && $existing?->class !== $previous->declaration()) {
            throw new InvalidSource('Keep the node ID and version when editing a file.');
        }
        if (! $previous) {
            foreach ($this->files as $other) {
                if (strcasecmp($other->name, $file->name) === 0) {
                    throw new SourceConflict('This class name already exists.');
                }
            }
            if ($existing) {
                throw new InvalidSource('Duplicate node ID.');
            }
        }

        return $candidate;
    }

    public function delete(string $name, string $revision, NodeUsage $usage): void
    {
        if (! $this->directory || ! is_dir($this->directory)) {
            abort(404);
        }
        $this->locked(LOCK_EX, function () use ($name, $revision, $usage): void {
            clearstatcache();
            $file = $this->read($name);
            if ($revision !== $file->revision()) {
                throw new SourceConflict('Source revision changed.');
            }
            $type = $file->inspect()['type'];
            if ($usage->inUse($type)) {
                throw new NodeInUse('This type is referenced by a workspace, composition or active run.');
            }
            $path = $this->path($name);
            if (! unlink($path)) {
                throw new SourceStorageException('Cannot remove source');
            }
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate($path, true);
            }
        });
    }
}
