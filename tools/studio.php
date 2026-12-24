<?php

declare(strict_types=1);

use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__).'/vendor/autoload.php';

$root = dirname(__DIR__);
$source = realpath($argv[1] ?? $root.'/../aldente-web/packages/studio/dist');
if ($source === false || ! is_file($source.'/release.json')) {
    throw new RuntimeException('Use composer studio <built Studio directory> with a connected AlDente Studio build.');
}
$release = json_decode((string) file_get_contents($source.'/release.json'), true, 32, JSON_THROW_ON_ERROR);
$expected = json_decode((string) file_get_contents($root.'/studio.lock.json'), true, 32, JSON_THROW_ON_ERROR);
if ($expected !== $release) {
    throw new RuntimeException('Incompatible frontend. Check studio.lock.json.');
}
$manifest = json_decode((string) file_get_contents($source.'/.vite/manifest.json'), true, 32, JSON_THROW_ON_ERROR);
if (! is_array($manifest) || ! is_array($manifest['index.html'] ?? null) || ! isset($manifest['index.html']['file'], $manifest['index.html']['css'])) {
    throw new RuntimeException('Studio entry is missing.');
}
$assets = [];
foreach (new DirectoryIterator($source.'/assets') as $asset) {
    if ($asset->isDot()) {
        continue;
    }
    if ($asset->isLink() || ! $asset->isFile() || ! preg_match('/^[A-Za-z0-9_-]+\.(css|js)$/D', $asset->getFilename())) {
        throw new RuntimeException('Invalid Studio asset '.$asset->getFilename());
    }
    $assets['assets/'.$asset->getFilename()] = $asset->getPathname();
}
foreach ($manifest as $entry) {
    if (! is_array($entry) || ! is_string($entry['file'] ?? null) || ! is_array($entry['css'] ?? [])) {
        throw new RuntimeException('Invalid Studio manifest.');
    }
    foreach ([$entry['file'], ...($entry['css'] ?? [])] as $item) {
        if (! is_string($item) || ! isset($assets[$item])) {
            throw new RuntimeException('Missing Studio asset.');
        }
    }
}
$fs = new Filesystem;
$dest = $root.'/resources/studio';
$tmp = $root.'/resources/.studio-'.bin2hex(random_bytes(8));
try {
    foreach ($assets as $name => $path) {
        $fs->copy($path, $tmp.'/'.$name);
    }
    foreach (['release.json', '.vite/manifest.json'] as $file) {
        $fs->copy($source.'/'.$file, $tmp.'/'.$file);
    }
    $fs->remove($dest);
    $fs->rename($tmp, $dest);
} finally {
    $fs->remove($tmp);
}
echo "Installed Studio assets.\n";
