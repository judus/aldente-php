<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Execution;

use Maduser\Aldente\Graph\Compilation\Step;
use Maduser\Aldente\Graph\NodeError;

/** An observation at a node boundary. The actual objects stay in this process. */
final readonly class Frame
{
    /**
     * @param  array<string,string|int|float|bool|object>  $inputs
     * @param  array<string,string|int|float|bool|object>|null  $outputs
     */
    public function __construct(public string $id, public Step $step, public array $inputs, public ?array $outputs = null, public bool $skipped = false, public ?NodeError $error = null, public bool $unconsumed = false, public ?Iteration $iteration = null) {}

    public function unhandled(): bool
    {
        return $this->error !== null && ($this->step->errorConsumers === 0 || $this->unconsumed);
    }

    /**
     * Capture actual signal types before presenters reduce objects to safe previews.
     *
     * @return array{values:array<string,array<string,scalar>>,types:array<string,array<string,string>>}
     */
    public function inspect(): array
    {
        $result = ['inputs' => [], 'controls' => [], 'outputs' => []];
        $types = [];
        if ($this->iteration) {
            $result['iteration'] = $this->iteration->progress();
        }
        foreach ($this->inputs as $key => $value) {
            $side = isset($this->step->sources[$key]) || ! isset($this->step->operation->schema->controls[$key]) ? 'inputs' : 'controls';
            $types[$side][$key] = get_debug_type($value);
            $result[$side][$key] = is_object($value) ? $types[$side][$key] : $value;
        }
        if ($this->error) {
            $result['exception'] = [
                'class' => $this->error->exceptionClass,
                'code' => $this->error->code,
                'route' => $this->unhandled() ? 'Unhandled' : 'onError',
                'time' => $this->error->occurredAt->format(DATE_ATOM),
            ];
        } else {
            foreach ($this->outputs ?? [] as $key => $value) {
                $types['outputs'][$key] = get_debug_type($value);
                $result['outputs'][$key] = $this->step->outputs[$key]->present($value, $this->id);
            }
        }

        return ['values' => $result, 'types' => $types];
    }
}
