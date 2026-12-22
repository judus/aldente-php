<?php

declare(strict_types=1);

namespace Werft\Laravel\Execution;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $created_at
 * @property array<string,array{before:string,after:string}> $boundaries
 * @property int $id
 * @property string $uuid
 * @property string $workflow
 * @property string $owner
 * @property string $actor
 * @property string $name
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
    protected $table = 'werft_runs';

    protected $guarded = [];

    protected $hidden = ['scope', 'snapshot', 'owner', 'actor', 'inspection', 'results'];

    public const ACTIVE = ['queued', 'running', 'pausing', 'paused', 'resuming', 'stepping', 'cancelling'];

    protected function casts(): array
    {
        return ['boundaries' => 'array', 'breakpoints' => 'array', 'snapshot' => 'encrypted', 'inspection' => 'encrypted', 'results' => 'encrypted', 'revision' => 'integer', 'total' => 'integer', 'done' => 'integer'];
    }

    /** Compare-and-swap so a worker cannot overwrite an incoming user command.
     * @param  array<string,mixed>  $changes
     */
    public function transition(array $changes): bool
    {
        $next = clone $this;
        $next->fill($changes);
        $next->revision++;

        return self::query()->whereKey($this->id)->where('revision', $this->revision)->update($next->getDirty()) === 1;
    }

    /** @return array<string,mixed> */
    public function summary(): array
    {
        return ['id' => $this->uuid, 'workflow' => $this->workflow, 'name' => $this->name, 'status' => $this->status,
            'done' => $this->done, 'total' => $this->total, 'node' => $this->node, 'phase' => $this->phase, 'error' => $this->error, 'revision' => $this->revision, 'created' => $this->created_at->toISOString()];
    }

    /** @return array<string,mixed> */
    public function detail(bool $debug): array
    {
        return $this->summary() + [
            'breakpoints' => (object) ($debug ? $this->breakpoints : []),
            'inspection' => $debug && $this->inspection !== null ? json_decode($this->inspection, false, 64, JSON_THROW_ON_ERROR) : null,
            'outputs' => $this->results !== null ? json_decode($this->results, false, 64, JSON_THROW_ON_ERROR) : [],
        ];
    }

    /** @return array<string,mixed> */
    public static function finish(string $status, ?string $error = null): array
    {
        return compact('status', 'error') + ['inspection' => null, 'snapshot' => null, 'deadline' => null];
    }
}
