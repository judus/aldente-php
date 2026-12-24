<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

use Maduser\Aldente\Graph\Exceptions\InvalidNodeSchema;
use Maduser\Aldente\UI\Control;
use Maduser\Aldente\UI\Element;

final readonly class NodeSchema
{
    /**
     * @param  array<string,Input>  $inputs
     * @param  array<string,Control>  $controls
     * @param  array<string,Output>  $outputs
     * @param  list<string>  $bottomPorts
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
        public InputPolicy $inputPolicy,
        public ?Routing $routing,
        private array $bottomPorts,
    ) {}

    /**
     * @param  list<Input>  $inputs
     * @param  list<Element>  $controls
     * @param  list<Output>  $outputs
     * @param  list<string>  $bottomPorts
     */
    public static function create(
        string $id,
        ?string $name = null,
        string $category = 'Custom',
        array $inputs = [],
        array $controls = [],
        array $outputs = [],
        int $version = 1,
        InputPolicy $inputPolicy = InputPolicy::All,
        ?Routing $routing = null,
        array $bottomPorts = [],
    ): self {
        $name ??= ucwords(str_replace('_', ' ', $id));
        if (! preg_match('/^[a-z][a-z0-9_]{0,55}$/D', $id) || $version < 1 || $version > 999999 || trim($name) === '' || trim($category) === '') {
            throw new InvalidNodeSchema("Invalid node ID, version, name or category for $id");
        }
        self::checkList($inputs, Input::class);
        self::checkList($outputs, Output::class);
        self::checkList($controls, Element::class);

        $in = $out = $fields = [];
        foreach ($inputs as $input) {
            if (isset($in[$input->name])) {
                throw new InvalidNodeSchema("Duplicate input $input->name on $id");
            }
            $in[$input->name] = $input;
        }
        foreach ($controls as $element) {
            foreach ($element->fields() as $field) {
                if (isset($in[$field->name]) || isset($fields[$field->name])) {
                    throw new InvalidNodeSchema("Duplicate field $field->name on $id");
                }
                $fields[$field->name] = $field;
                if ($field->connectable) {
                    $in[$field->name] = new Input($field->name, $field->type, $field->label);
                }
            }
        }
        foreach ($outputs as $output) {
            if ($output->name === 'onError' || isset($out[$output->name])) {
                throw new InvalidNodeSchema("Reserved or duplicate output $output->name on $id");
            }
            $out[$output->name] = $output;
        }

        $standalone = array_diff_key($in, $out, $fields) + array_diff_key($out, $in, $fields);
        self::checkBottomPorts($id, $bottomPorts, $standalone);

        $generic = $routing === Routing::Inputs || array_filter($in, static fn (Input $p) => TypeVariable::tryFrom($p->type) !== null);
        if (! $generic && ($routing === Routing::Cases || array_filter($out, static fn (Output $p) => TypeVariable::tryFrom($p->type) !== null))) {
            throw new InvalidNodeSchema('Generic outputs require a generic input');
        }
        if ($inputPolicy === InputPolicy::Any && ! $in && $routing !== Routing::Inputs) {
            throw new InvalidNodeSchema('Any requires inputs');
        }
        $schema = new self($id.'_v'.$version, $name, $category, $in, $fields, $out, $controls, $inputPolicy, $routing, $bottomPorts);
        try {
            json_encode($schema->spec(), JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidNodeSchema("Cannot encode schema $id", previous: $e);
        }

        return $schema;
    }

    /**
     * @param  array<mixed>  $ports
     * @param  array<string,Port>  $available
     */
    private static function checkBottomPorts(string $id, array $ports, array $available): void
    {
        if (! array_is_list($ports)) {
            throw new InvalidNodeSchema("Expected an ordered list of bottom ports on $id");
        }
        $placed = [];
        foreach ($ports as $key) {
            if (! is_string($key) || isset($placed[$key]) || ! isset($available[$key])) {
                throw new InvalidNodeSchema("Each bottom port must name one distinct standalone socket on $id");
            }
            $placed[$key] = true;
        }
    }

    /** @param array<mixed> $items */
    private static function checkList(array $items, string $type): void
    {
        if (! array_is_list($items)) {
            throw new InvalidNodeSchema("Expected a list of $type");
        }
        foreach ($items as $item) {
            if (! $item instanceof $type) {
                throw new InvalidNodeSchema("Expected $type");
            }
        }
    }

    /** @return array<string,mixed> */
    public function spec(): array
    {
        return [
            'bottomPorts' => $this->bottomPorts,
            'title' => $this->name,
            'routing' => $this->routing ? ['kind' => $this->routing->value, 'rows' => $this->routing->defaults()] : null,
            'error' => (new Output('onError', NodeError::class, 'onError'))->spec(),
            'category' => $this->category,
            'inputs' => array_map(fn (Input $p) => $p->spec(), array_values($this->inputs)),
            'outputs' => array_map(fn (Output $p) => $p->spec(), array_values($this->outputs)),
            'controls' => array_map(fn (Control $c) => $c->spec(), array_values($this->controls)),
            'layout' => array_map(fn (Element $e) => $e->layout(), $this->layout),
        ];
    }
}
