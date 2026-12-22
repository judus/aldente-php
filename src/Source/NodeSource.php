<?php

declare(strict_types=1);

namespace Werft\Laravel\Source;

use Composer\Autoload\ClassLoader;
use LogicException;
use PhpParser\Node as Ast;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Werft\Graph\NodeInterface;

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

    /** @return array{type:string,spec:array<string,mixed>} */
    public function inspect(): array
    {
        $class = $this->declaration();
        $php = (new PhpExecutableFinder)->find(false);
        if (! $php) {
            throw new \RuntimeException('PHP CLI is required to inspect nodes.');
        }
        $file = tempnam(sys_get_temp_dir(), 'werft-');
        if (! $file) {
            throw new \RuntimeException('Cannot allocate temporary node file');
        }
        try {
            if (file_put_contents($file, $this->source) !== strlen($this->source)) {
                throw new \RuntimeException('Cannot stage node file');
            }
            $autoload = dirname((new \ReflectionClass(ClassLoader::class))->getFileName(), 2).'/autoload.php';
            $process = new Process([$php, '-d', 'memory_limit=128M', '-d', 'display_errors=stderr', __DIR__.'/../../resources/inspect.php', $autoload, $file, $class], timeout: 5);
            try {
                $process->run();
            } catch (ProcessTimedOutException) {
                throw new LogicException('Schema inspection exceeded five seconds.');
            }
            if (! $process->isSuccessful() || $process->getErrorOutput() !== '') {
                throw new LogicException(trim($process->getErrorOutput()) ?: 'Schema inspection failed.');
            }
            $result = json_decode($process->getOutput(), true, 64, JSON_THROW_ON_ERROR);
            if (! is_string($result['type'] ?? null) || ! is_array($result['spec'] ?? null)) {
                throw new LogicException('Expected a node schema.');
            }

            return $result;
        } finally {
            unlink($file);
        }
    }

    /** @return class-string<NodeInterface> */
    public function declaration(): string
    {
        static $parser;
        $parser ??= (new ParserFactory)->createForHostVersion();
        $stmts = (new NodeTraverser(new NameResolver))->traverse($parser->parse($this->source) ?? []);
        $strict = $stmts[0] ?? null;
        $ns = $stmts[1] ?? null;
        if (count($stmts) !== 2 || ! $strict instanceof Stmt\Declare_ || $strict->stmts !== null || count($strict->declares) !== 1 || $strict->declares[0]->key->name !== 'strict_types' || ! $strict->declares[0]->value instanceof Ast\Scalar\Int_ || $strict->declares[0]->value->value !== 1 || ! $ns instanceof Stmt\Namespace_ || $ns->name?->toString() !== 'Werft\Nodes') {
            throw new LogicException('Keep declare(strict_types=1) and namespace Werft\Nodes.');
        }
        $class = null;
        foreach ($ns->stmts as $stmt) {
            if ($stmt instanceof Stmt\Use_ || $stmt instanceof Stmt\GroupUse || $stmt instanceof Stmt\Nop) {
                continue;
            }
            if (! $stmt instanceof Stmt\Class_ || $class !== null || $stmt->name?->name !== $this->name || ! $stmt->isFinal() || $stmt->extends || count($stmt->implements) !== 1 || $stmt->implements[0]->toString() !== NodeInterface::class) {
                throw new LogicException('Expected a single final class '.$this->name.' implementing NodeInterface with no top-level code.');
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

        return 'Werft\\Nodes\\'.$this->name;
    }
}
