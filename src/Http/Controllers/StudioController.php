<?php

declare(strict_types=1);

namespace Werft\Laravel\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Werft\Graph\Catalog\Registry;
use Werft\Graph\Exceptions\InvalidGraph;
use Werft\Graph\Exceptions\OutputLimitExceeded;
use Werft\Graph\Execution\Runner;
use Werft\Laravel\Exceptions\StudioConfigurationException;
use Werft\Laravel\Source\SourceStore;

final class StudioController
{
    private const DIST = __DIR__.'/../../../resources/studio/';

    public function index(SourceStore $sources): View
    {
        $manifest = self::DIST.'.vite/manifest.json';
        if (! is_file($manifest)) {
            throw new StudioConfigurationException('Build Werft Studio assets before serving the editor.');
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

        return view('werft::studio', ['entry' => $entry, 'editor' => $sources->canEdit()]);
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

        return response()->json((object) $catalog);
    }

    public function run(Request $request, Runner $runner): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 262144, 413);
        try {
            $doc = json_decode($request->getContent(), false, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return response()->json(['message' => 'Malformed graph JSON'], 422);
        }
        try {
            return response()->json($runner->run($doc));
        } catch (InvalidGraph|OutputLimitExceeded $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }
}
