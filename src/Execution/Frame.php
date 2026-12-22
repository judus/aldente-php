<?php

declare(strict_types=1);

namespace Werft\Graph\Execution;

use Werft\Graph\Compilation\Step;

/** An observation at a node boundary. The actual objects stay in this process. */
final readonly class Frame
{
    /**
     * @param  array<string,string|int|float|bool|object>  $inputs
     * @param  array<string,string|int|float|bool|object>|null  $outputs
     */
    public function __construct(public string $id, public Step $step, public array $inputs, public ?array $outputs = null, public bool $skipped = false) {}

    /** @return array<string,array<string,scalar>> */
    public function inspect(): array
    {
        $result = ['inputs' => [], 'controls' => [], 'outputs' => []];
        foreach ($this->inputs as $key => $value) {
            $side = isset($this->step->sources[$key]) || ! isset($this->step->operation->schema->controls[$key]) ? 'inputs' : 'controls';
            $result[$side][$key] = is_object($value) ? get_debug_type($value) : $value;
        }
        foreach ($this->outputs ?? [] as $key => $value) {
            $result['outputs'][$key] = $this->step->operation->schema->outputs[$key]->present($value, $this->id);
        }

        return $result;
    }
}
