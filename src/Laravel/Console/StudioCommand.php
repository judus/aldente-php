<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Console;

use DirectoryIterator;
use Illuminate\Console\Command;
use Maduser\Aldente\Laravel\Exceptions\StudioConfigurationException;
use Symfony\Component\Filesystem\Filesystem;

final class StudioCommand extends Command
{
    protected $signature = 'aldente:studio {source? : Built Studio directory}';

    protected $description = 'Install the matching AlDente App assets into this Laravel application';

    public function handle(): int
    {
        $root = dirname(__DIR__, 3);
        $path = $this->argument('source') ?? base_path('node_modules/@maduser/aldente-app/packages/studio/dist');
        if (! is_string($path)) {
            throw new StudioConfigurationException('Expected a Studio directory path.');
        }
        $source = realpath($path);
        if ($source === false || ! is_file($source.'/release.json')) {
            throw new StudioConfigurationException('Install @maduser/aldente-app or pass its built Studio directory.');
        }
        $release = json_decode((string) file_get_contents($source.'/release.json'), true, 32, JSON_THROW_ON_ERROR);
        $expected = json_decode((string) file_get_contents($root.'/studio.lock.json'), true, 32, JSON_THROW_ON_ERROR);
        if ($expected !== $release) {
            throw new StudioConfigurationException('Incompatible frontend. Check studio.lock.json.');
        }
        $manifest = json_decode((string) file_get_contents($source.'/.vite/manifest.json'), true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($manifest) || ! is_array($manifest['index.html'] ?? null) || ! isset($manifest['index.html']['file'], $manifest['index.html']['css']) || ! is_array($manifest['index.html']['css']) || ! array_is_list($manifest['index.html']['css']) || $manifest['index.html']['css'] === []) {
            throw new StudioConfigurationException('Studio entry is missing.');
        }
        $assets = [];
        foreach (new DirectoryIterator($source.'/assets') as $asset) {
            if ($asset->isDot()) {
                continue;
            }
            if ($asset->isLink() || ! $asset->isFile() || ! preg_match('/^[A-Za-z0-9_-]+\.(css|js)$/D', $asset->getFilename())) {
                throw new StudioConfigurationException('Invalid Studio asset '.$asset->getFilename());
            }
            $assets['assets/'.$asset->getFilename()] = $asset->getPathname();
        }
        foreach ($manifest as $entry) {
            if (! is_array($entry) || ! is_string($entry['file'] ?? null) || ! is_array($entry['css'] ?? [])) {
                throw new StudioConfigurationException('Invalid Studio manifest.');
            }
            foreach ([$entry['file'], ...($entry['css'] ?? [])] as $item) {
                if (! is_string($item) || ! isset($assets[$item])) {
                    throw new StudioConfigurationException('Missing Studio asset.');
                }
            }
        }
        $fs = new Filesystem;
        $dest = resource_path('studio');
        $tmp = resource_path('.studio-'.bin2hex(random_bytes(8)));
        try {
            foreach ($assets as $name => $path) {
                $fs->copy($path, $tmp.'/'.$name);
            }
            foreach (['release.json', '.vite/manifest.json'] as $file) {
                $fs->copy($source.'/'.$file, $tmp.'/'.$file);
            }
            $old = $tmp.'-previous';
            if (file_exists($dest)) {
                $previous = $dest.'/release.json';
                $metadata = ! is_link($dest) && is_file($previous) ? json_decode((string) file_get_contents($previous), true, 32, JSON_THROW_ON_ERROR) : null;
                if (! is_array($metadata) || ($metadata['package'] ?? null) !== '@maduser/aldente-app') {
                    throw new StudioConfigurationException('The Studio destination is not a managed installation.');
                }
                $fs->rename($dest, $old);
            }
            try {
                $fs->rename($tmp, $dest);
            } catch (\Throwable $error) {
                if (is_dir($old)) {
                    $fs->rename($old, $dest);
                }
                throw $error;
            }
            $fs->remove($old);
        } finally {
            $fs->remove($tmp);
        }
        $this->components->info('Installed Studio assets.');

        return self::SUCCESS;
    }
}
