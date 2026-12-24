<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Laravel\Exceptions\StudioConfigurationException;
use Maduser\Aldente\Laravel\Source\SourceStore;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class StudioController
{
    private const DIST = __DIR__.'/../../../../resources/studio/';

    public function index(SourceStore $sources): View
    {
        $manifest = self::DIST.'.vite/manifest.json';
        if (! is_file($manifest)) {
            throw new StudioConfigurationException('Build AlDente Studio assets before serving the editor.');
        }
        $json = file_get_contents($manifest);
        if ($json === false) {
            throw new StudioConfigurationException('Cannot read Studio asset manifest');
        }
        try {
            $assets = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new StudioConfigurationException('Invalid Studio asset manifest', previous: $error);
        }
        $entry = is_array($assets) ? ($assets['index.html'] ?? null) : null;
        if (! is_array($entry) || ! is_string($entry['file'] ?? null) || ! is_array($entry['css'] ?? null) || ! array_is_list($entry['css']) || array_filter($entry['css'], 'is_string') !== $entry['css']) {
            throw new StudioConfigurationException('Expected a Studio entry script and styles');
        }

        return view('aldente::studio', ['entry' => $entry, 'keys' => Gate::allows('aldente.issueKey'), 'editor' => $sources->canEdit()]);
    }

    public function asset(string $file): BinaryFileResponse
    {
        $path = self::DIST.'assets/'.$file;
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => str_ends_with($file, '.js') ? 'text/javascript' : 'text/css', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    public function catalog(Registry $registry, SourceStore $sources): JsonResponse
    {
        $catalog = $registry->catalog();
        if ($sources->canEdit()) {
            foreach ($sources->sourceNames() as $type => $name) {
                $catalog[$type]['source'] = $name;
            }
        }

        return response()->json((object) $catalog, 200, ['X-Aldente-Api' => '1']);
    }
}
