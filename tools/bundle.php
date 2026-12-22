<?php

declare(strict_types=1);
use Composer\InstalledVersions;
use Werft\Studio\Exceptions\BundleException;

require dirname(__DIR__).'/vendor/autoload.php';
// Private Composer artifact repository. Include only the runtime and built UI.
$root = dirname(__DIR__, 2);
$dest = dirname(__DIR__).'/dist';
if (! is_dir($dest) && ! mkdir($dest)) {
    throw new BundleException('Cannot create dist');
}
if (! is_file($root.'/graph-laravel/resources/studio/.vite/manifest.json')) {
    throw new BundleException('Build Studio before bundling');
}
foreach (['graph-php' => ['src', 'workflow.schema.json'], 'graph-laravel' => ['src', 'config', 'database/migrations', 'routes', 'resources', 'workspace.schema.json']] as $name => $paths) {
    $base = $root.'/'.$name.'/';
    $json = file_get_contents($base.'composer.json');
    if ($json === false) {
        throw new BundleException("Cannot read $name/composer.json");
    }
    $package = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
    if (! is_array($package) || ($package['name'] ?? null) !== 'werft/'.$name) {
        throw new BundleException("Invalid package manifest for $name");
    }
    $package['version'] = InstalledVersions::getPrettyVersion('werft/'.$name) ?? throw new BundleException("Missing version for $name");
    unset($package['repositories'],$package['scripts'],$package['require-dev']);
    $zip = new ZipArchive;
    $file = $dest.'/'.$name.'-'.$package['version'].'.zip';
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new BundleException("Cannot open $file");
    }
    if (! $zip->addFromString('composer.json', json_encode($package, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))) {
        throw new BundleException("Cannot include $name/composer.json");
    }
    foreach ([...$paths, 'README.md'] as $entry) {
        $path = $base.$entry;
        if (is_dir($path)) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
            foreach ($files as $item) {
                if (! $item instanceof SplFileInfo) {
                    throw new BundleException("Expected a file in $path");
                }
                $relative = substr($item->getPathname(), strlen($base));
                if (! $zip->addFile($item->getPathname(), $relative)) {
                    throw new BundleException("Cannot include $relative");
                }
            }
        } elseif (! $zip->addFile($path, $entry)) {
            throw new BundleException("Cannot include $entry");
        }
    }
    if (! $zip->close()) {
        throw new BundleException("Cannot write $file");
    }
    echo $file.PHP_EOL;
}
