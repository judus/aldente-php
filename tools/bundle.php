<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$version = $argv[1] ?? '';
if (! preg_match('/^\d+\.\d+\.\d+$/D', $version)) {
    throw new InvalidArgumentException('Usage: composer bundle <version>, for example composer bundle 0.1.0');
}
if (! is_file($root.'/resources/studio/.vite/manifest.json') ||
    file_get_contents($root.'/studio.lock.json') === false ||
    json_decode((string) file_get_contents($root.'/resources/studio/release.json'), true, 32, JSON_THROW_ON_ERROR) !== json_decode((string) file_get_contents($root.'/studio.lock.json'), true, 32, JSON_THROW_ON_ERROR)) {
    throw new RuntimeException('Run composer studio with the pinned release before bundling.');
}
$package = json_decode((string) file_get_contents($root.'/composer.json'), true, 32, JSON_THROW_ON_ERROR);
if (! is_array($package) || $package['name'] !== 'maduser/aldente') {
    throw new RuntimeException('Invalid AlDente manifest.');
}
unset($package['scripts'],$package['require-dev']);
$package['version'] = $version;
$dest = $root.'/dist';
if (! is_dir($dest) && ! mkdir($dest)) {
    throw new RuntimeException('Cannot create dist directory.');
}
$path = $dest.'/maduser-aldente-'.$version.'.zip';
$zip = new ZipArchive;
if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true ||
    ! $zip->addFromString('composer.json', json_encode($package, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))) {
    throw new RuntimeException('Cannot create package.');
}
$files = ['README.md', 'workflow.schema.json', 'workspace.schema.json'];
foreach (['src', 'config', 'routes', 'resources', 'database/migrations'] as $folder) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->isLink()) {
            throw new RuntimeException('Invalid distribution file.');
        }
        $files[] = substr($file->getPathname(), strlen($root) + 1);
    }
}
foreach ($files as $file) {
    if (! $zip->addFile($root.'/'.$file, $file)) {
        throw new RuntimeException("Cannot add $file");
    }
}
if (! $zip->close()) {
    throw new RuntimeException('Could not finish package.');
}
echo $path.PHP_EOL;
