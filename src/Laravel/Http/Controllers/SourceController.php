<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maduser\Aldente\Laravel\Exceptions\InvalidSource;
use Maduser\Aldente\Laravel\Exceptions\SourceConflict;
use Maduser\Aldente\Laravel\Source\NodeSource;
use Maduser\Aldente\Laravel\Source\SourceStore;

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
                throw new InvalidSource('Expected source and revision.');
            }
            $file = new NodeSource($name, $data->source);
            $operation = $this->sources->save($file, $data->revision);

            return response()->json($file->document() + $operation, $data->revision === null ? 201 : 200);
        } catch (SourceConflict $error) {
            return response()->json(['message' => $error->getMessage()], 409);
        } catch (InvalidSource $error) {
            $details = ['message' => $error->getMessage()];
            if ($error->sourceLine !== null) {
                $details['line'] = $error->sourceLine;
            }

            return response()->json($details, 422);
        } catch (\JsonException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }
}
