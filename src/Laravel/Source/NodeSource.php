<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Source;

use Composer\Autoload\ClassLoader;
use Maduser\Aldente\Graph\Catalog\Operation;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Laravel\Exceptions\InvalidSource;
use Maduser\Aldente\Laravel\Exceptions\SourceStorageException;
use Maduser\Aldente\Laravel\Exceptions\StudioConfigurationException;
use PhpParser\Error;
use PhpParser\Node as Ast;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

final readonly class NodeSource
{
    public function __construct(public string $name, public string $source)
    {
        if (! preg_match('/^[A-Z][A-Za-z0-9]{0,55}$/D', $name)) {
            throw new InvalidSource('Use a PHP class name beginning with a capital letter (up to 56 letters or digits).');
        }
        if ($source === '' || strlen($source) > 65536 || ! mb_check_encoding($source, 'UTF-8') || str_contains($source, "\0")) {
            throw new InvalidSource('Supply UTF-8 PHP source up to 64 KiB.');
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
            throw new StudioConfigurationException('PHP CLI is required to inspect nodes.');
        }
        $file = tempnam(sys_get_temp_dir(), 'aldente-');
        if (! $file) {
            throw new SourceStorageException('Cannot allocate temporary node file');
        }
        try {
            if (file_put_contents($file, $this->source) !== strlen($this->source)) {
                throw new SourceStorageException('Cannot stage node file');
            }
            $loader = (new \ReflectionClass(ClassLoader::class))->getFileName();
            if ($loader === false) {
                throw new StudioConfigurationException('Unable to locate Composer autoload file.');
            }
            $autoload = dirname($loader, 2).'/autoload.php';
            $process = new Process([$php, '-d', 'memory_limit=128M', '-d', 'display_errors=stderr', __DIR__.'/../../../resources/inspect.php', $autoload, $file, $class], timeout: 5);
            try {
                $process->run();
            } catch (ProcessTimedOutException $error) {
                throw new InvalidSource('Schema inspection exceeded five seconds.', previous: $error);
            }
            if (! $process->isSuccessful() || $process->getErrorOutput() !== '') {
                throw new InvalidSource(trim($process->getErrorOutput()) ?: 'Schema inspection failed.');
            }
            try {
                $result = json_decode($process->getOutput(), true, 64, JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) {
                throw new InvalidSource('Schema inspection must return only the node schema.', previous: $error);
            }
            if (! is_array($result) || ! is_string($result['type'] ?? null) || ! is_array($result['spec'] ?? null)) {
                throw new InvalidSource('Expected a node schema.');
            }

            $spec = [];
            foreach ($result['spec'] as $key => $value) {
                if (! is_string($key)) {
                    throw new InvalidSource('Expected named fields in the schema');
                }
                $spec[$key] = $value;
            }

            return ['type' => $result['type'], 'spec' => $spec];
        } finally {
            unlink($file);
        }
    }

    /** Called after checking the declaration, in the inspector or the host. */
    public static function load(string $path, string $class): Operation
    {
        require_once $path;
        if (! class_exists($class, false)) {
            throw new InvalidSource("Missing declaration for $class");
        }

        return Operation::describe($class);
    }

    public function declaration(): string
    {
        static $parser;
        if (! $parser instanceof Parser) {
            $parser = (new ParserFactory)->createForHostVersion();
        }
        try {
            $stmts = (new NodeTraverser(new NameResolver))->traverse($parser->parse($this->source) ?? []);
        } catch (Error $error) {
            throw new InvalidSource($error->getRawMessage(), $error->getStartLine(), $error);
        }
        $strict = $stmts[0] ?? null;
        $ns = $stmts[1] ?? null;
        if (count($stmts) !== 2 || ! $strict instanceof Stmt\Declare_ || $strict->stmts !== null || count($strict->declares) !== 1 || $strict->declares[0]->key->name !== 'strict_types' || ! $strict->declares[0]->value instanceof Ast\Scalar\Int_ || $strict->declares[0]->value->value !== 1 || ! $ns instanceof Stmt\Namespace_ || $ns->name?->toString() !== 'Maduser\Aldente\Nodes') {
            throw new InvalidSource('Keep declare(strict_types=1) and namespace Maduser\Aldente\Nodes.');
        }
        $class = null;
        foreach ($ns->stmts as $stmt) {
            if ($stmt instanceof Stmt\Use_ || $stmt instanceof Stmt\GroupUse || $stmt instanceof Stmt\Nop) {
                continue;
            }
            if (! $stmt instanceof Stmt\Class_ || $class !== null || $stmt->name?->name !== $this->name || ! $stmt->isFinal() || $stmt->extends || count($stmt->implements) !== 1 || $stmt->implements[0]->toString() !== NodeInterface::class) {
                throw new InvalidSource('Expected a single final class '.$this->name.' implementing NodeInterface with no top-level code.');
            }
            $class = $stmt;
        }
        if (! $class) {
            throw new InvalidSource('Missing node class '.$this->name);
        }
        foreach ($class->stmts as $member) {
            if (! $member instanceof Stmt\ClassMethod && ! $member instanceof Stmt\Nop) {
                throw new InvalidSource('Use methods and promoted constructor dependencies only.');
            }
        }
        $constructor = $class->getMethod('__construct');
        if ($constructor && ! $constructor->isPublic()) {
            throw new InvalidSource('The node constructor must be public.');
        }

        return 'Maduser\\Aldente\\Nodes\\'.$this->name;
    }
}
