<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Execution;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Maduser\Aldente\Laravel\Exceptions\ResultStorageException;

/**
 * @property Carbon $created_at
 * @property array<string,array{before:string,after:string}> $boundaries
 * @property int $id
 * @property string $uuid
 * @property string $workflow
 * @property string $owner
 * @property string $actor
 * @property string $name
 * @property string $exceptions
 * @property array<string,string>|null $trace
 * @property string $status
 * @property int $revision
 * @property int $total
 * @property int $done
 * @property string|null $snapshot
 * @property string|null $node
 * @property string|null $phase
 * @property string|null $error
 * @property string|null $results
 * @property string|null $inspection
 * @property array<string,string> $breakpoints
 */
final class Run extends Model
{
    protected $table = 'aldente_runs';

    protected $guarded = [];

    protected $hidden = ['scope', 'snapshot', 'owner', 'actor', 'inspection', 'results'];

    public const ACTIVE = ['queued', 'running', 'pausing', 'paused', 'resuming', 'stepping', 'cancelling'];

    protected function casts(): array
    {
        return ['trace' => 'array', 'boundaries' => 'array', 'breakpoints' => 'array', 'snapshot' => 'encrypted', 'inspection' => 'encrypted', 'results' => 'encrypted', 'revision' => 'integer', 'total' => 'integer', 'done' => 'integer'];
    }

    /** Compare-and-swap so a worker cannot overwrite an incoming user command.
     * @param  array<string,mixed>  $changes
     */
    public function transition(array $changes): bool
    {
        $next = clone $this;
        $next->fill($changes);
        $next->revision++;

        return self::query()->whereKey($this->id)->where('revision', $this->revision)->update(array_intersect_key($next->getAttributes(), $changes + ['revision' => true])) === 1;
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        return ['id' => $this->uuid, 'workflow' => $this->workflow, 'name' => $this->name, 'status' => $this->status,
            'done' => $this->done, 'total' => $this->total, 'node' => $this->node, 'phase' => $this->phase, 'error' => $this->error, 'revision' => $this->revision, 'created' => $this->created_at->toISOString()];
    }

    /** @return array{outputs:array<array-key,mixed>,trace:object,inspection:?object,inspectionTypes:?object,...} */
    public function detail(bool $debug): array
    {
        $outputs = $this->results !== null ? json_decode($this->results, false, 64, JSON_THROW_ON_ERROR) : [];
        if (! is_array($outputs)) {
            throw new ResultStorageException('Invalid result list');
        }
        if (! $debug) {
            $outputs = array_values(array_filter($outputs, static fn (mixed $item) => $item instanceof \stdClass && ! ($item->preview ?? false)));
        }

        $values = $types = null;
        if ($debug && $this->inspection !== null) {
            $inspection = json_decode($this->inspection, false, 64, JSON_THROW_ON_ERROR);
            if (! $inspection instanceof \stdClass || ! property_exists($inspection, 'types')) {
                throw new ResultStorageException('Invalid run inspection');
            }
            $values = $inspection->values ?? null;
            $types = $inspection->types;
            if (! $values instanceof \stdClass || ($types !== null && ! $types instanceof \stdClass)) {
                throw new ResultStorageException('Invalid inspection values or types');
            }
        }

        return [
            'trace' => (object) ($debug ? $this->trace : []),
            'breakpoints' => (object) ($debug ? $this->breakpoints : []),
            'inspection' => $values,
            'inspectionTypes' => $types,
            'outputs' => $outputs,
        ] + $this->summary();
    }

    /** @return array<string,mixed> */
    public static function finish(string $status, ?string $error = null): array
    {
        return compact('status', 'error') + ['inspection' => null, 'snapshot' => null, 'deadline' => null];
    }
}
