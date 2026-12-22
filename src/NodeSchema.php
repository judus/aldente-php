<?php

declare(strict_types=1);

namespace Werft\Graph;

use LogicException;
use Werft\Graph\UI\Control;
use Werft\Graph\UI\Element;

final readonly class NodeSchema
{
    /**
     * @param  array<string,Input>  $inputs
     * @param  array<string,Control>  $controls
     * @param  array<string,Output>  $outputs
     * @param  list<Element>  $layout
     */
    private function __construct(
        public string $type,
        public string $name,
        public string $category,
        public array $inputs,
        public array $controls,
        public array $outputs,
        private array $layout,
    ) {}

    /**
     * @param  list<Input>  $inputs
     * @param  list<Element>  $controls
     * @param  list<Output>  $outputs
     */
    public static function create(
        string $id,
        ?string $name = null,
        string $category = 'Custom',
        array $inputs = [],
        array $controls = [],
        array $outputs = [],
        int $version = 1,
    ): self {
        $name ??= ucwords(str_replace('_', ' ', $id));
        if (! preg_match('/^[a-z][a-z0-9_]{0,55}$/D', $id) || $version < 1 || $version > 999999 || trim($name) === '' || trim($category) === '') {
            throw new LogicException("Invalid node ID, version, name or category for $id");
        }
        self::checkList($inputs, Input::class);
        self::checkList($outputs, Output::class);
        self::checkList($controls, Element::class);
        if (! $outputs) {
            throw new LogicException("Declare at least one output on $id");
        }

        $in = $out = $fields = [];
        foreach ($inputs as $input) {
            if (isset($in[$input->name])) {
                throw new LogicException("Duplicate input $input->name on $id");
            }
            $in[$input->name] = $input;
        }
        foreach ($controls as $element) {
            foreach ($element->fields() as $field) {
                if (isset($in[$field->name]) || isset($fields[$field->name])) {
                    throw new LogicException("Duplicate field $field->name on $id");
                }
                $fields[$field->name] = $field;
                if ($field->connectable) {
                    $in[$field->name] = new Input($field->name, $field->type, $field->label);
                }
            }
        }
        foreach ($outputs as $output) {
            if (isset($out[$output->name])) {
                throw new LogicException("Duplicate output $output->name on $id");
            }
            $out[$output->name] = $output;
        }

        $schema = new self($id.'_v'.$version, $name, $category, $in, $fields, $out, $controls);
        if (! mb_check_encoding($schema->spec(), 'UTF-8')) {
            throw new LogicException("Invalid UTF-8 in schema $id");
        }

        return $schema;
    }

    /** @param array<mixed> $items */
    private static function checkList(array $items, string $type): void
    {
        if (! array_is_list($items)) {
            throw new LogicException("Expected a list of $type");
        }
        foreach ($items as $item) {
            if (! $item instanceof $type) {
                throw new LogicException("Expected $type");
            }
        }
    }

    /** @return array<string,mixed> */
    public function spec(): array
    {
        return [
            'title' => $this->name,
            'category' => $this->category,
            'inputs' => array_map(fn (Input $p) => $p->spec(), array_values($this->inputs)),
            'outputs' => array_map(fn (Output $p) => $p->spec(), array_values($this->outputs)),
            'controls' => array_map(fn (Control $c) => $c->spec(), array_values($this->controls)),
            'layout' => array_map(fn (Element $e) => $e->layout(), $this->layout),
        ];
    }
}
