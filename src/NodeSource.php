<?php

declare(strict_types=1);

namespace Werft\Laravel;

use LogicException;
use PhpParser\Node as Ast;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Werft\Graph\Node;
use Werft\Graph\Operation;

/** Read a node signature without loading the PHP file or invoking attributes. */
final readonly class NodeSource
{
    public function __construct(public string $name, public string $source)
    {
        if (! preg_match('/^[A-Z][A-Za-z0-9]{0,55}$/D', $name)) {
            throw new LogicException('Use a PHP class name beginning with a capital letter (up to 56 letters or digits).');
        }
        if ($source === '' || strlen($source) > 65536 || ! mb_check_encoding($source, 'UTF-8') || str_contains($source, "\0")) {
            throw new LogicException('Supply UTF-8 PHP source up to 64 KiB.');
        }
    }

    public function revision(): string
    {
        return hash('sha256', $this->source);
    }

    /** @return array{name:string,source:string,revision:string} */
    public function document(): array
    {
        return ['name' => $this->name, 'revision' => $this->revision(), 'source' => $this->source];
    }

    public function lint(): void
    {
        $php = (new PhpExecutableFinder)->find(false);
        if (! $php) {
            throw new \RuntimeException('PHP CLI is required for linting.');
        }
        $process = new Process([$php, '-n', '-l'], null, null, $this->source, 5);
        $process->run();
        if (! $process->isSuccessful()) {
            throw new LogicException(trim($process->getOutput().$process->getErrorOutput()));
        }
    }

    public function operation(): Operation
    {
        $class = $this->declaration();
        $node = $this->metadata($class);
        $operation = $this->signature($class, $node);
        if (! mb_check_encoding($operation->spec(), 'UTF-8')) {
            throw new LogicException('Node metadata and defaults must be valid UTF-8.');
        }

        return $operation;
    }

    private function declaration(): Stmt\Class_
    {
        static $parser;
        $parser ??= (new ParserFactory)->createForHostVersion();
        $stmts = (new NodeTraverser(new NameResolver))->traverse($parser->parse($this->source) ?? []);
        $strict = $stmts[0] ?? null;
        $ns = $stmts[1] ?? null;
        if (count($stmts) !== 2 || ! $strict instanceof Stmt\Declare_ || $strict->stmts !== null || count($strict->declares) !== 1 || $strict->declares[0]->key->name !== 'strict_types' || $this->literal($strict->declares[0]->value) !== 1 || ! $ns instanceof Stmt\Namespace_ || $ns->name?->toString() !== 'Werft\Nodes') {
            throw new LogicException('Keep declare(strict_types=1) and namespace Werft\Nodes.');
        }
        $class = null;
        foreach ($ns->stmts as $stmt) {
            if ($stmt instanceof Stmt\Use_ || $stmt instanceof Stmt\GroupUse || $stmt instanceof Stmt\Nop) {
                continue;
            }
            if (! $stmt instanceof Stmt\Class_ || $class !== null || $stmt->name?->name !== $this->name || ! $stmt->isFinal() || $stmt->extends || $stmt->implements) {
                throw new LogicException('Expected a single final class '.$this->name.' with no top-level code.');
            }
            $class = $stmt;
        }
        if (! $class) {
            throw new LogicException('Missing node class '.$this->name);
        }
        foreach ($class->stmts as $member) {
            if (! $member instanceof Stmt\ClassMethod && ! $member instanceof Stmt\Nop) {
                throw new LogicException('Use methods and promoted constructor dependencies only.');
            }
        }
        $constructor = $class->getMethod('__construct');
        if ($constructor && ! $constructor->isPublic()) {
            throw new LogicException('The node constructor must be public.');
        }

        return $class;
    }

    private function metadata(Stmt\Class_ $class): Node
    {
        if (count($class->attrGroups) !== 1 || count($class->attrGroups[0]->attrs) !== 1) {
            throw new LogicException('Declare one #[Node] attribute.');
        }
        $attr = $class->attrGroups[0]->attrs[0];
        if ($attr->name->toString() !== Node::class || count($attr->args) !== 3) {
            throw new LogicException('Expected #[Node(id, title, category)].');
        }
        $args = [];
        foreach ($attr->args as $arg) {
            if ($arg->name || ! $arg->value instanceof Ast\Scalar\String_) {
                throw new LogicException('Use three positional strings in #[Node].');
            }
            $args[] = $arg->value->value;
        }

        return new Node(...$args);
    }

    private function signature(Stmt\Class_ $class, Node $node): Operation
    {
        $method = $class->getMethod('__invoke');
        if (! $method || ! $method->isPublic() || $method->isStatic() || ! $method->returnType instanceof Ast\Identifier) {
            throw new LogicException('Define a public, typed __invoke method.');
        }
        $params = [];
        $optional = false;
        foreach ($method->params as $param) {
            if (! $param->type instanceof Ast\Identifier || $param->byRef || $param->variadic || ! $param->var instanceof Ast\Expr\Variable || ! is_string($param->var->name)) {
                throw new LogicException('Use typed, non-variadic parameters.');
            }
            if ($optional && ! $param->default) {
                throw new LogicException('Place required inputs before controls with defaults.');
            }
            $optional = $param->default !== null;
            $params[$param->var->name] = ['type' => $param->type->name, 'optional' => $optional, 'default' => $param->default ? $this->literal($param->default) : null];
        }

        return Operation::signature('Werft\\Nodes\\'.$this->name, $node, $params, $method->returnType->name);
    }

    private function literal(Ast\Expr $expr): string|bool|int
    {
        if ($expr instanceof Ast\Scalar\String_ || $expr instanceof Ast\Scalar\Int_) {
            return $expr->value;
        }
        if ($expr instanceof Ast\Expr\UnaryMinus && $expr->expr instanceof Ast\Scalar\Int_) {
            return -$expr->expr->value;
        }
        if ($expr instanceof Ast\Expr\ConstFetch && in_array(strtolower($expr->name->toString()), ['true', 'false'], true)) {
            return strtolower($expr->name->toString()) === 'true';
        }
        throw new LogicException('Use a literal string, boolean or integer as the default.');
    }
}
