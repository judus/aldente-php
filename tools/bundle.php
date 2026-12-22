<?php

declare(strict_types=1);
use Composer\InstalledVersions;

require dirname(__DIR__).'/vendor/autoload.php';
// Private Composer artifact repository. Include only the runtime and built UI.
$root = dirname(__DIR__, 2);
$dest = dirname(__DIR__).'/dist';
if (! is_dir($dest) && ! mkdir($dest)) {
    throw new RuntimeException('Cannot create dist');
}
if (! is_file($root.'/graph-laravel/resources/studio/.vite/manifest.json')) {
    throw new RuntimeException('Build Studio before bundling');
}
foreach (['graph-php' => ['src', 'workflow.schema.json'], 'graph-laravel' => ['src', 'config', 'database/migrations', 'routes', 'resources', 'workspace.schema.json']] as $name => $paths) {
    $base = $root.'/'.$name.'/';
    $package = json_decode(file_get_contents($base.'composer.json'), true, 64, JSON_THROW_ON_ERROR);
    $package['version'] = InstalledVersions::getPrettyVersion('werft/'.$name);
    unset($package['repositories'],$package['scripts'],$package['require-dev']);
    $zip = new ZipArchive;
    $file = $dest.'/'.$name.'-'.$package['version'].'.zip';
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("Cannot open $file");
    }
    $zip->addFromString('composer.json', json_encode($package, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    foreach ([...$paths, 'README.md'] as $entry) {
        $path = $base.$entry;
        if (is_dir($path)) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $item) {
                $relative = substr($item->getPathname(), strlen($base));
                if (! $zip->addFile($item->getPathname(), $relative)) {
                    throw new RuntimeException("Cannot include $relative");
                }
            }
        } elseif (! $zip->addFile($path, $entry)) {
            throw new RuntimeException("Cannot include $entry");
        }
    }
    if (! $zip->close()) {
        throw new RuntimeException("Cannot write $file");
    }
    echo $file.PHP_EOL;
}
