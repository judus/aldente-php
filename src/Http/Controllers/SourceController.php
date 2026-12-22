<?php

declare(strict_types=1);

namespace Werft\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpParser\Error;
use Werft\Laravel\Source\NodeSource;
use Werft\Laravel\Source\SourceStore;

final readonly class SourceController
{
    public function __construct(private SourceStore $sources) {}

    private function authorize(): void
    {
        abort_unless($this->sources->canEdit(), 403);
    }

    public function show(string $name): JsonResponse
    {
        $this->authorize();

        return response()->json($this->sources->read($name)->document());
    }

    public function save(Request $request, string $name): JsonResponse
    {
        $this->authorize();
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 400000, 413);
        try {
            // Keep line endings, whitespace and empty strings out of Laravel's input normalization.
            $data = json_decode($request->getContent(), false, 8, JSON_THROW_ON_ERROR);
            if (! is_object($data) || count((array) $data) !== 2 || ! is_string($data->source ?? null) || ! property_exists($data, 'revision') || ($data->revision !== null && (! is_string($data->revision) || ! preg_match('/^[a-f0-9]{64}$/D', $data->revision)))) {
                throw new \LogicException('Expected source and revision.');
            }
            $file = new NodeSource($name, $data->source);
            $operation = $this->sources->save($file, $data->revision);

            return response()->json($file->document() + $operation, $data->revision === null ? 201 : 200);
        } catch (Error $error) {
            return response()->json(['message' => $error->getRawMessage(), 'line' => $error->getStartLine()], 422);
        } catch (\JsonException|\LogicException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }
}
