<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Execution;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Maduser\Aldente\Graph\Execution\Frame;
use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Graph\Nodes\Flow\RepeatUntil;
use Maduser\Aldente\Laravel\Exceptions\ResultStorageException;
use Maduser\Aldente\Laravel\Nodes\Ai\Agent;
use Maduser\Aldente\Laravel\Nodes\Cv\SelectReferences;

/** Opt-in, short-lived observations. Never call application presenters or serialize objects. */
final class InspectionTrace
{
    private const TTL = 900;

    private int $bytes = 0;

    private bool $limited = false;

    private ?float $started = null;

    /** @var list<array<string,mixed>> */
    private array $entries = [];

    public function __construct(private readonly string $uuid) {}

    public function start(): void
    {
        $this->started = microtime(true);
    }

    public function record(Frame $frame): void
    {
        if ($this->limited) {
            return;
        }
        $duration = $this->started === null ? null : round(max(0, microtime(true) - $this->started) * 1000, 3);
        $this->started = null;
        $path = [];
        for ($i = $frame->iteration; $i; $i = $i->parent) {
            $path[] = ['loop' => $i->send, 'index' => $i->index, 'count' => $i->count];
        }
        $inputs = array_intersect_key($frame->inputs, $frame->step->sources);
        $outputs = $frame->outputs ?? [];
        if ($frame->error && ! $frame->unhandled()) {
            $outputs['onError'] = $frame->error;
        }
        $entry = [
            'node' => $frame->id, 'path' => array_reverse($path), 'ms' => $duration,
            'state' => $frame->skipped ? 'skipped' : ($frame->error ? ($frame->unhandled() ? 'unhandled' : 'routed') : 'executed'),
            'inputs' => (object) self::preview($inputs), 'outputs' => (object) self::preview($outputs),
        ];
        $trace = $outputs['trace'] ?? null;
        if ($trace instanceof JsonDocument && in_array($frame->step->operation->class, [Agent::class, SelectReferences::class, RepeatUntil::class], true)) {
            $entry['details'] = self::sections($trace);
        }
        $this->bytes += strlen(json_encode($entry, JSON_THROW_ON_ERROR));
        if (count($this->entries) >= 512 || $this->bytes > 131072) {
            $this->limited = true;

            return;
        }
        $this->entries[] = $entry;
    }

    /** @param array<string,scalar|object> $values
     * @return array<string,scalar> */
    private static function preview(array $values): array
    {
        $result = [];
        foreach ($values as $key => $value) {
            $result[$key] = is_object($value) ? '['.get_debug_type($value).']' : (is_string($value) && mb_strlen($value) > 160 ? mb_substr($value, 0, 160).'…' : $value);
        }

        return $result;
    }

    /** @return list<array{title:string,body:string}> */
    private static function sections(JsonDocument $document): array
    {
        $value = $document->jsonSerialize();
        $items = [];
        if (is_array($value)) {
            foreach ($value as $pass) {
                if ($pass instanceof \stdClass && is_int($pass->iteration ?? null) && is_bool($pass->done ?? null)) {
                    $items['Pass '.$pass->iteration.($pass->done ? ' · complete' : ' · repeat')] = $pass->report ?? 'No report';
                }
            }
        } elseif ($value instanceof \stdClass) {
            $items = get_object_vars($value);
        }
        $sections = [];
        $remaining = 32768;
        foreach ($items as $name => $item) {
            $text = is_string($item) ? $item : JsonDocument::fromValue($item)->encode(true);
            $limit = min(8192, $remaining);
            if (strlen($text) > $limit) {
                $text = mb_strcut($text, 0, $limit, 'UTF-8')."\n[truncated]";
            }
            $sections[] = ['title' => ucfirst((string) $name), 'body' => $text];
            $remaining -= strlen($text);
            if ($remaining <= 0) {
                $sections[] = ['title' => 'Trace limit', 'body' => 'Remaining sections omitted.'];
                break;
            }
        }

        return $sections;
    }

    private static function key(string $id): string
    {
        return 'aldente.inspection.'.$id;
    }

    public function publish(): void
    {
        $payload = json_encode(['entries' => $this->entries, 'limited' => $this->limited, 'expires' => now()->getTimestamp() + self::TTL], JSON_THROW_ON_ERROR);
        if (! Cache::put(self::key($this->uuid), Crypt::encryptString($payload), self::TTL)) {
            throw new ResultStorageException('Could not cache execution trace.');
        }
    }

    public static function read(string $id): ?object
    {
        $value = Cache::get(self::key($id));
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            throw new ResultStorageException('Invalid inspection trace.');
        }
        $payload = json_decode(Crypt::decryptString($value), false, 64, JSON_THROW_ON_ERROR);
        if (! is_object($payload)) {
            throw new ResultStorageException('Invalid inspection trace.');
        }

        return $payload;
    }
}
