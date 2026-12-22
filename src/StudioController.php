<?php

declare(strict_types=1);

namespace Werft\Laravel;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Werft\Graph\InvalidGraph;
use Werft\Graph\Registry;
use Werft\Graph\Runner;

final class StudioController
{
    private const DIST = __DIR__.'/../resources/studio/';

    public function index(): View
    {
        $manifest = self::DIST.'.vite/manifest.json';
        if (! is_file($manifest)) {
            throw new \RuntimeException('Build Werft Studio assets before serving the editor.');
        }
        $entry = json_decode(file_get_contents($manifest), true, 32, JSON_THROW_ON_ERROR)['index.html'];

        return view('werft::studio', ['entry' => $entry]);
    }

    public function asset(string $file): BinaryFileResponse
    {
        $path = self::DIST.'assets/'.$file;
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => str_ends_with($file, '.js') ? 'text/javascript' : 'text/css', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    public function catalog(Registry $registry): JsonResponse
    {
        return response()->json((object) $registry->catalog());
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
        } catch (InvalidGraph $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }
}
