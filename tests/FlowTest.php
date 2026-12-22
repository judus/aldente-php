<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Werft\Graph as G;
use Werft\Graph\Execution\Frame;
use Werft\Graph\Execution\Runner;
use Werft\Graph\Nodes;

require_once __DIR__.'/WorkflowFixtures.php';

final class Choice implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create('choice', controls: [new G\UI\TextInput('branch', 'a')], outputs: [new G\ConditionalOutput('a', 'string', group: 'choice'), new G\ConditionalOutput('b', 'string', group: 'choice')]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return match ($context->getString('branch')) {
            'a' => ['a' => 'hello'],
            'both' => ['a' => '', 'b' => ''],
            default => [],
        };
    }
}

final class FlowTest extends TestCase
{
    use WorkflowFixtures;

    /** @param list<class-string> $nodes */
    private function runner(array $nodes): Runner
    {
        return new Runner(new G\Compilation\Compiler(new G\Catalog\Registry($nodes)), static function (string $class) {
            self::assertNotSame(Nodes\Length::class, $class, 'An inactive node was resolved');

            return new $class;
        });
    }

    public function test_inactive_cables_skip_resolution_and_public_outputs(): void
    {
        $doc = $this->doc([$this->block('a', 'choice_v1'), $this->block('b', 'length_v1')], [$this->wire('a', 'b', 'text', 'b')], outputs: [$this->binding('yes', 'a', 'a'), $this->binding('no', 'b', 'result')]);
        $skips = [];
        $out = $this->runner([Choice::class, Nodes\Length::class])->run($doc, [], static function (Frame $frame) use (&$skips): void {
            if ($frame->skipped) {
                $skips[] = $frame->id;
            }
        });
        self::assertSame(['b'], $skips);
        self::assertSame(['hello'], array_column($out, 'value'));
    }

    public function test_groups_require_exactly_one_output(): void
    {
        foreach (['none', 'both'] as $branch) {
            try {
                $this->runner([Choice::class])->run($this->doc([$this->block('a', 'choice_v1', compact('branch'))]));
                self::fail('Expected invalid output');
            } catch (G\Exceptions\InvalidNodeOutput $e) {
                self::assertSame('choice', $e->output);
            }
        }
    }

    public function test_error_is_a_live_object_and_disconnected_errors_fail(): void
    {
        $runner = $this->runner([Nodes\RaiseError::class, Nodes\ErrorDetails::class]);
        $raise = $this->block('a', 'raise_error_v1', ['message' => 'secret']);
        $raise->onError = true;
        $doc = $this->doc([$raise, $this->block('b', 'error_details_v1')], [$this->wire('a', 'b', 'error', 'onError')], outputs: [$this->binding('details', 'b', 'exception')]);
        $events = [];
        $result = $runner->run($doc, [], static function (Frame $frame) use (&$events): void {
            if ($frame->error) {
                self::assertSame('secret', $frame->error->context->getString('message'));
                self::assertSame('a', $frame->error->nodeId);
                self::assertSame('onError', $frame->inspect()['exception']['route']);
                $events[] = $frame->error;
            }
            if ($frame->id === 'b' && ! $frame->outputs) {
                self::assertSame($events[0], $frame->inputs['error']);
            }
        });
        self::assertSame([RuntimeException::class], array_column($result, 'value'));
        $this->expectExceptionMessage('secret');
        $runner->run($this->doc([$raise]));
    }
}
