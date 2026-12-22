<?php

declare(strict_types=1);

namespace Werft\Graph;

use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use Werft\Graph\UI\Control;
use Werft\Graph\UI\Element;

final readonly class Operation
{
    /** @param class-string<NodeInterface> $class
     * @param array<string,Input> $inputs
     * @param array<string,Control> $controls
     * @param array<string,Output> $outputs */
    private function __construct(public string $class, public NodeSchemaInterface $schema, public array $inputs, public array $controls, public array $outputs, private bool $withContext) {}

    /** @param class-string $class */
    public static function describe(string $class): self
    {
        $reflection = new ReflectionClass($class);
        if (! is_subclass_of($class, NodeInterface::class) || ! $reflection->isInstantiable() || ! $reflection->hasMethod('execute')) {
            throw new LogicException("$class must implement NodeInterface and declare execute()");
        }
        $schema = $class::getSchema();
        if (! preg_match('/^[a-z][a-z0-9_]{0,55}_v[1-9][0-9]{0,5}$/D', $schema->type()) || trim($schema->name()) === '' || trim($schema->category()) === '') {
            throw new LogicException("Invalid node ID, name or category on $class");
        }
        self::checkList($schema->inputs(), Input::class);
        self::checkList($schema->outputs(), Output::class);
        self::checkList($schema->controls(), Element::class);
        $inputs = $controls = $outputs = $arguments = [];
        foreach ($schema->inputs() as $input) {
            if (isset($inputs[$input->name])) {
                throw new LogicException("Invalid or duplicate input on $class");
            }
            $inputs[$input->name] = $input;
            $arguments[$input->name] = $input->type;
        }
        foreach ($schema->controls() as $element) {
            foreach ($element->fields() as $field) {
                if (isset($arguments[$field->name])) {
                    throw new LogicException("Duplicate argument $field->name");
                }
                $controls[$field->name] = $field;
                $arguments[$field->name] = $field->type;
                if ($field->connectable) {
                    $inputs[$field->name] = new Input($field->name, $field->type, $field->label);
                }
            }
        }
        foreach ($schema->outputs() as $output) {
            if (isset($outputs[$output->name])) {
                throw new LogicException("Invalid or duplicate output on $class");
            }
            $outputs[$output->name] = $output;
        }
        if (! $outputs) {
            throw new LogicException("Declare at least one output on $class");
        }
        $withContext = self::checkExecution($class, $reflection->getMethod('execute'), $arguments);
        $op = new self($class, $schema, $inputs, $controls, $outputs, $withContext);
        if (! mb_check_encoding($op->spec(), 'UTF-8')) {
            throw new LogicException('Invalid UTF-8 in schema');
        }

        return $op;
    }

    /** @param array<string,string> $arguments */
    private static function checkExecution(string $class, \ReflectionMethod $method, array $arguments): bool
    {
        $return = $method->getReturnType();
        if (! $method->isPublic() || $method->isStatic() || $method->isVariadic() || $method->returnsReference() || ! $return instanceof ReflectionNamedType || $return->allowsNull() || ! is_a($return->getName(), NodeResultInterface::class, true)) {
            throw new LogicException("Declare public execute() returning NodeResultInterface on $class");
        }
        $withContext = false;
        foreach ($method->getParameters() as $param) {
            $name = $param->getName();
            $type = $param->getType();
            if ($name === 'context') {
                $arguments[$name] = ExecutionContextInterface::class;
                $withContext = true;
            }
            $expected = $arguments[$name] ?? throw new LogicException("Undeclared argument $name on $class::execute");
            if ($param->isPassedByReference() || $param->isOptional() || ! $type instanceof ReflectionNamedType || $type->allowsNull() || $type->getName() !== $expected) {
                throw new LogicException("Expected required $expected \$$name on $class::execute");
            }
            unset($arguments[$name]);
        }
        if ($arguments) {
            throw new LogicException("Missing parameters on $class::execute: ".implode(', ', array_keys($arguments)));
        }

        return $withContext;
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

    /** @param array<string,mixed> $args */
    public function invoke(NodeInterface $node, array $args, ExecutionContextInterface $context): NodeResultInterface
    {
        if (! $node instanceof $this->class) {
            throw new LogicException("Resolver must provide $this->class");
        }
        if ($this->withContext) {
            $args['context'] = $context;
        }
        // The schema-specific method signature was checked at registration.
        $execute = \Closure::fromCallable([$node, 'execute']);

        return $execute(...$args);
    }

    /** @return array<string,mixed> */
    public function spec(): array
    {
        return [
            'title' => $this->schema->name(),
            'category' => $this->schema->category(),
            'inputs' => array_map(fn (Input $p) => $p->spec(), array_values($this->inputs)),
            'outputs' => array_map(fn (Output $p) => $p->spec(), array_values($this->outputs)),
            'controls' => array_map(fn (Control $c) => $c->spec(), array_values($this->controls)),
            'layout' => array_map(fn (Element $e) => $e->layout(), $this->schema->controls()),
        ];
    }
}
