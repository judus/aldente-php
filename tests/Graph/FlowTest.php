<?php

declare(strict_types=1);

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Graph\Execution\Frame;
use Maduser\Aldente\Graph\Execution\Runner;
use Maduser\Aldente\Graph\Nodes;
use Maduser\Aldente\UI;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/WorkflowFixtures.php';

final class Choice implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create('choice', controls: [new UI\TextInput('branch', 'a')], outputs: [new G\ConditionalOutput('a', 'string', group: 'choice'), new G\ConditionalOutput('b', 'string', group: 'choice')]);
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
            self::assertNotSame(Nodes\Text\Length::class, $class, 'An inactive node was resolved');

            return new $class;
        });
    }

    public function test_inactive_cables_skip_resolution_and_public_outputs(): void
    {
        $doc = $this->doc([$this->block('a', 'choice_v1'), $this->block('b', 'length_v1')], [$this->wire('a', 'b', 'text', 'b')], outputs: [$this->binding('yes', 'a', 'a'), $this->binding('no', 'b', 'result')]);
        $skips = [];
        $out = $this->runner([Choice::class, Nodes\Text\Length::class])->run($doc, [], static function (Frame $frame) use (&$skips): void {
            if ($frame->skipped) {
                $skips[] = $frame->id;
            }
        });
        self::assertSame(['b'], $skips);
        self::assertSame(['hello'], array_column($out, 'value'));
    }

    public function test_inactive_control_cable_never_falls_back_to_the_local_value(): void
    {
        $runner = $this->runner([Choice::class, Nodes\Errors\RaiseError::class]);
        $doc = $this->doc([$this->block('choice', 'choice_v1'), $this->block('fail', 'raise_error_v1')], [$this->wire('choice', 'fail', 'message', 'b')]);
        self::assertSame([], $runner->run($doc));
    }

    public function test_workflow_cannot_publish_a_raw_error_through_a_composition(): void
    {
        $raise = $this->block('a', 'raise_error_v1');
        $raise->onError = true;
        $def = $this->composition('wrapped', $raise, [$this->binding('problem', 'a', 'onError')]);
        $doc = $this->doc([$this->block('b', 'wrapped')], definitions: [$def], outputs: [$this->binding('raw', 'b', 'problem')]);
        $this->expectException(G\Exceptions\InvalidGraph::class);
        $this->runner([Nodes\Errors\RaiseError::class])->run($doc);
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
        $runner = $this->runner([Nodes\Errors\RaiseError::class, Nodes\Errors\ErrorDetails::class]);
        $raise = $this->block('a', 'raise_error_v1', ['message' => 'secret']);
        $raise->onError = true;
        $doc = $this->doc([$raise, $this->block('b', 'error_details_v1')], [$this->wire('a', 'b', 'error', 'onError')], outputs: [$this->binding('details', 'b', 'exception')]);
        $events = [];
        $result = $runner->run($doc, [], static function (Frame $frame) use (&$events): void {
            if ($frame->error) {
                self::assertSame('secret', $frame->error->context->getString('message'));
                self::assertSame('a', $frame->error->nodeId);
                self::assertSame('onError', $frame->inspect()['values']['exception']['route']);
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

    public function test_last_skipped_handler_fails_before_an_unrelated_step_and_reports_the_original_error(): void
    {
        $runner = $this->runner([Nodes\Errors\RaiseError::class, Nodes\Flow\Compare::class, Nodes\Values\Text::class]);
        $a = $this->block('a', 'raise_error_v1');
        $b = $this->block('b', 'text_v1');
        $a->onError = $b->onError = true;
        $doc = $this->doc([$a, $b, $this->block('both', 'compare_v1'), $this->block('after', 'text_v1')], [
            $this->wire('a', 'both', 'left', 'onError'), $this->wire('b', 'both', 'right', 'onError'),
        ]);
        $events = [];
        try {
            $runner->run($doc, [], static function (Frame $frame) use (&$events): void {
                self::assertNotSame('after', $frame->id);
                if ($frame->unhandled()) {
                    $events[] = $frame->error;
                }
            });
            self::fail('Expected the original exception');
        } catch (RuntimeException $error) {
            self::assertCount(1, $events);
            self::assertSame($error, $events[0]?->exception);
        }
    }

    public function test_contract_errors_and_explicit_failure_bypass_error_routing(): void
    {
        $runner = $this->runner([Choice::class, Nodes\Errors\RaiseError::class, Nodes\Errors\FailWorkflow::class, Nodes\Errors\ErrorDetails::class]);
        $bad = $this->block('bad', 'choice_v1', ['branch' => 'both']);
        $bad->onError = true;
        $fail = $this->block('fail', 'fail_workflow_v1');
        $fail->onError = true;
        $doc = $this->doc([$bad, $fail, $this->block('catch', 'error_details_v1')], [
            $this->wire('bad', 'fail', 'error', 'onError'), $this->wire('fail', 'catch', 'error', 'onError'),
        ]);
        try {
            $runner->run($doc);
            self::fail('Contract errors cannot be handled');
        } catch (G\Exceptions\InvalidNodeOutput $error) {
            self::assertSame('choice', $error->output);
        }
        $bad->type = 'raise_error_v1';
        $bad->values = new stdClass;
        $this->expectException(G\Exceptions\WorkflowFailed::class);
        $runner->run($doc);
    }

    public function test_switch_keeps_stable_case_ids_and_merges_only_one_active_input(): void
    {
        $runner = $this->runner([Nodes\Values\Text::class, Nodes\Flow\SwitchCase::class, Nodes\Flow\Merge::class, Nodes\Text\Length::class]);
        $switch = $this->block('route', 'switch_v1', ['selector' => 'x']);
        $switch->routes = [(object) ['id' => 'c1', 'label' => 'Paid', 'value' => 'x']];
        $doc = $this->doc([$this->block('s', 'text_v1'), $switch, $this->block('merge', 'merge_v1'), $this->block('skip', 'length_v1')], [
            $this->wire('s', 'route', 'value'), $this->wire('route', 'merge', 'b', 'c1'), $this->wire('route', 'merge', 'a', 'default'), $this->wire('route', 'skip', 'text', 'default'),
        ], outputs: [$this->binding('merged', 'merge', 'result')]);
        $outputs0 = $runner->run($doc);
        self::assertSame('Hello AlDente', $outputs0[0]['value'] ?? null);
        $switch->routes[0]->label = 'Changed';
        $outputs1 = $runner->run($doc);
        self::assertSame('Hello AlDente', $outputs1[0]['value'] ?? null);
    }

    public function test_select_preserves_empty_values_and_a_wired_condition_overrides_the_toggle(): void
    {
        $runner = $this->runner([Nodes\Values\Text::class, Nodes\Flow\Compare::class, Nodes\Flow\Select::class]);
        $select = $this->block('select', 'select_v1', ['condition' => false]);
        $doc = $this->doc([
            $this->block('original', 'text_v1', ['text' => 'Sea']),
            $this->block('replacement', 'text_v1', ['text' => '']),
            $select,
        ], [
            $this->wire('original', 'select', 'ifFalse'),
            $this->wire('replacement', 'select', 'ifTrue'),
        ], outputs: [$this->binding('value', 'select', 'result')]);
        self::assertSame(['Sea'], array_column($runner->run($doc), 'value'));
        $doc->root->nodes[] = $this->block('match', 'compare_v1');
        $doc->root->cables[] = $this->wire('original', 'match', 'left');
        $doc->root->cables[] = $this->wire('original', 'match', 'right');
        $doc->root->cables[] = $this->wire('match', 'select', 'condition');
        self::assertSame([''], array_column($runner->run($doc), 'value'));
    }

    public function test_select_requires_both_values_to_be_active(): void
    {
        $doc = $this->doc([$this->block('branch', 'choice_v1'), $this->block('select', 'select_v1')], [
            $this->wire('branch', 'select', 'ifTrue', 'a'),
            $this->wire('branch', 'select', 'ifFalse', 'b'),
        ], outputs: [$this->binding('value', 'select', 'result')]);
        self::assertSame([], $this->runner([Choice::class, Nodes\Flow\Select::class])->run($doc));
    }

    public function test_select_rejects_incompatible_alternatives_before_execution(): void
    {
        $doc = $this->doc([
            $this->block('text', 'text_v1'),
            $this->block('length', 'length_v1'),
            $this->block('select', 'select_v1'),
        ], [
            $this->wire('text', 'length', 'text'),
            $this->wire('text', 'select', 'ifTrue'),
            $this->wire('length', 'select', 'ifFalse'),
        ]);
        $this->expectException(G\Exceptions\InvalidGraph::class);
        $this->expectExceptionMessage('No common input type');
        $this->runner([Nodes\Values\Text::class, Nodes\Text\Length::class, Nodes\Flow\Select::class])->run($doc);
    }

    public function test_merge_rejects_multiple_values_and_coalesce_uses_port_order(): void
    {
        $runner = $this->runner([Nodes\Values\Text::class, Nodes\Flow\Merge::class, Nodes\Flow\Coalesce::class, Nodes\Collections\Collect::class]);
        $merge = $this->block('m', 'coalesce_v1');
        $doc = $this->doc([$this->block('b', 'text_v1', ['text' => 'second']), $this->block('a', 'text_v1', ['text' => 'first']), $merge], [$this->wire('b', 'm', 'b'), $this->wire('a', 'm', 'a')], outputs: [$this->binding('value', 'm', 'result')]);
        $outputs2 = $runner->run($doc);
        self::assertSame('first', $outputs2[0]['value'] ?? null);
        $merge->type = 'collect_v1';
        $outputs3 = $runner->run($doc);
        self::assertSame('2 items', $outputs3[0]['value'] ?? null);
        $merge->type = 'merge_v1';
        $this->expectException(DomainException::class);
        $runner->run($doc);
    }

    public function test_incompatible_routed_values_fail_before_any_node_executes(): void
    {
        $runner = $this->runner([Nodes\Values\Text::class, Nodes\Flow\IfElse::class, Nodes\Text\Length::class, Nodes\Flow\Merge::class]);
        $doc = $this->doc([$this->block('s', 'text_v1'), $this->block('r', 'if_else_v1'), $this->block('n', 'length_v1'), $this->block('m', 'merge_v1')], [$this->wire('s', 'r', 'value'), $this->wire('r', 'n', 'text', 'true'), $this->wire('n', 'm', 'a'), $this->wire('r', 'm', 'b', 'false')]);
        $this->expectException(G\Exceptions\InvalidGraph::class);
        $runner->run($doc);
    }
}
