<?php

declare(strict_types=1);

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Graph\Execution\Frame;
use Maduser\Aldente\Graph\Nodes;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/WorkflowFixtures.php';

interface LoopUser {}
final class LoopPerson implements LoopUser {}

final class LoopPeople implements G\NodeInterface
{
    public function __construct(public LoopPerson $person, public bool $invalid = false) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create('people', outputs: [new G\CollectionOutput('people', LoopPerson::class)]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['people' => new G\ValueList([$this->person, $this->invalid ? new stdClass : $this->person])];
    }
}

final class LoopUsers implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create('users', inputs: [new G\CollectionInput('users', LoopUser::class)], outputs: [new G\Output('same', 'bool')]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $users = $context->getObject('users', G\ValueList::class)->items;

        return ['same' => $users[0] instanceof LoopUser && $users[0] === $users[1]];
    }
}

final class LoopTest extends TestCase
{
    use WorkflowFixtures;

    private function runner(bool $invalid = false): G\Execution\Runner
    {
        $registry = new G\Catalog\Registry([LoopPeople::class, LoopUsers::class, Nodes\Collections\ForEachNode::class, Nodes\Collections\Flatten::class, Nodes\Collections\LoopBreak::class, Nodes\Collections\LoopContinue::class, Nodes\Json\JsonDecode::class, Nodes\Json\JsonExtract::class, Nodes\Json\JsonEncode::class, Nodes\Flow\SwitchCase::class, Nodes\Values\Text::class, Nodes\Text\Join::class, Nodes\Flow\IfElse::class, Nodes\Collections\Collect::class]);

        return new G\Execution\Runner(new G\Compilation\Compiler($registry), static fn (string $class) => $class === LoopPeople::class ? new LoopPeople(new LoopPerson, $invalid) : new $class);
    }

    /** @return object{root:object{nodes:list<stdClass>,cables:list<stdClass>}&stdClass,interface:object{outputs:list<object>}&stdClass}&stdClass */
    private function loop(string $json): stdClass
    {
        return $this->doc([
            $this->block('encoder', 'json_encode_v1'),
            $this->block('data', 'json_decode_v1', ['json' => $json]),
            $this->block('send', 'for_each_v1'),
        ], [
            $this->wire('data', 'send', 'collection', 'document'),
            $this->wire('send', 'send', 'return', 'send'),
            $this->wire('send', 'encoder', 'value', 'results'),
        ], outputs: [$this->binding('json', 'encoder', 'json'), $this->binding('count', 'send', 'resultCount')]);
    }

    public function test_json_rows_are_ordered_and_empty_returns_once(): void
    {
        foreach (['[]', '[null,false,0,{"a":"x"}]'] as $json) {
            $after = [];
            $result = $this->runner()->run($this->loop($json), [], static function (Frame $f) use (&$after) {
                if ($f->outputs !== null) {
                    $after[] = [$f->id, $f->iteration?->index];
                }
            });
            self::assertSame($json, $result[0]['value']);
            self::assertSame($json === '[]' ? 0 : 4, $result[1]['value']);
            self::assertSame(['encoder', null], end($after));
            self::assertCount($json === '[]' ? 2 : 6, $after);
        }
    }

    public function test_branch_control_precedes_sibling_effects_and_dependencies_are_shared(): void
    {
        $d = $this->loop('["first","a","next","b","last"]');
        $g = $d->root;
        $g->nodes[] = $this->block('pick', 'json_extract_v1', ['pointer' => '']);
        $g->nodes[] = $this->block('effect', 'join_v1');
        $g->nodes[] = $this->block('constant', 'text_v1');
        $g->nodes[] = $this->block('decide', 'switch_v1');
        $g->nodes[] = $this->block('stop', 'loop_break_v1');
        $g->nodes[] = $this->block('skip', 'loop_continue_v1');
        array_push($g->cables, $this->wire('send', 'pick', 'document', 'send'), $this->wire('pick', 'effect', 'first', 'text'), $this->wire('constant', 'effect', 'second'), $this->wire('pick', 'decide', 'value', 'text'), $this->wire('pick', 'decide', 'selector', 'text'), $this->wire('decide', 'stop', 'trigger', 'case_b'), $this->wire('decide', 'skip', 'trigger', 'case_a'));
        $seen = [];
        $result = $this->runner()->run($d, [], static function (Frame $f) use (&$seen) {
            if (! $f->skipped && $f->outputs !== null) {
                $seen[$f->id][] = $f->inspect()['values']['iteration']['send'] ?? 'outside';
            }
        });
        self::assertSame('["first","next"]', $result[0]['value']);
        self::assertSame(['1 / 5', '3 / 5'], $seen['effect']);
        self::assertSame(['outside'], $seen['constant']);
        self::assertCount(4, $seen['send']);
    }

    public function test_branch_return_collects_only_active_indexes_including_zero(): void
    {
        $doc = $this->loop('["a","b","a"]');
        $g = $doc->root;
        $g->nodes[] = $this->block('pick', 'json_extract_v1', ['pointer' => '']);
        $g->nodes[] = $this->block('branch', 'switch_v1');
        $g->cables[1] = $this->wire('send', 'pick', 'document', 'send');
        $g->cables[] = $this->wire('send', 'branch', 'value', 'index');
        $g->cables[] = $this->wire('pick', 'branch', 'selector', 'text');
        $g->cables[] = $this->wire('branch', 'send', 'return', 'case_a');
        $result = $this->runner()->run($doc);
        self::assertSame('[0,2]', $result[0]['value']);
        self::assertSame(2, $result[1]['value']);
    }

    public function test_nested_loops_reset_each_iteration(): void
    {
        $d = $this->loop('[[1,2],[],[3]]');
        $g = $d->root;
        $g->nodes[] = $this->block('inner', 'for_each_v1');
        $g->cables[1] = $this->wire('send', 'inner', 'collection', 'send');
        $g->cables[] = $this->wire('inner', 'inner', 'return', 'send');
        $g->cables[] = $this->wire('inner', 'send', 'return', 'results');
        self::assertSame('[[1,2],[],[3]]', $this->runner()->run($d)[0]['value']);
        $g->nodes[] = $this->block('flatten', 'flatten_v1');
        $g->cables[2] = $this->wire('send', 'flatten', 'collection', 'results');
        $g->cables[] = $this->wire('flatten', 'encoder', 'value', 'results');
        self::assertSame('[1,2,3]', $this->runner()->run($d)[0]['value']);
    }

    public function test_flatten_rejects_single_level_before_execution(): void
    {
        $doc = $this->loop('[1]');
        $doc->root->nodes[] = $this->block('flat', 'flatten_v1');
        $doc->root->cables[] = $this->wire('send', 'flat', 'collection', 'results');
        $this->expectException(G\Exceptions\IncompatibleSocket::class);
        $this->runner()->run($doc, [], static fn () => self::fail('Expected preflight rejection'));
    }

    public function test_results_cannot_feed_their_own_return(): void
    {
        $doc = $this->loop('[1]');
        $doc->root->cables[1] = $this->wire('send', 'send', 'return', 'results');
        $this->expectException(G\Exceptions\InvalidGraph::class);
        $this->runner()->run($doc);

    }

    public function test_composed_loop_retains_native_objects_and_covariant_element_type(): void
    {
        $g = $this->loop('[]')->root;
        $d = $this->composition('each', $g->nodes[2], [$this->binding('results', 'send', 'results')]);
        $d->inputs = [$this->binding('items', 'send', 'collection')];
        $d->graph->nodes = array_slice($g->nodes, 2);
        $d->graph->cables = array_slice($g->cables, 1, 1);
        $doc = $this->doc([$this->block('source', 'people_v1'), $this->block('loop', 'each'), $this->block('sink', 'users_v1')], [$this->wire('source', 'loop', 'items', 'people'), $this->wire('loop', 'sink', 'users', 'results')], [$d], [$this->binding('same', 'sink', 'same')]);
        self::assertTrue($this->runner()->run($doc)[0]['value']);
        $this->expectException(G\Exceptions\InvalidNodeOutput::class);
        $this->runner(true)->run($doc);
    }

    public function test_return_type_is_independent_of_sent_objects(): void
    {
        $doc = $this->loop('[]');
        $doc->root->nodes[1] = $this->block('data', 'people_v1');
        $doc->root->cables[0] = $this->wire('data', 'send', 'collection', 'people');
        $doc->root->cables[1] = $this->wire('send', 'send', 'return', 'index');
        self::assertSame('[0,1]', $this->runner()->run($doc)[0]['value']);
        $doc->root->nodes[] = $this->block('users', 'users_v1');
        $doc->root->cables[] = $this->wire('send', 'users', 'users', 'results');
        $this->expectException(G\Exceptions\IncompatibleSocket::class);
        $this->runner()->run($doc, [], static fn () => self::fail('An index is not a user'));
    }

    public function test_malformed_scope_rejected_before_execution(): void
    {
        $d = $this->loop('[]');
        $d->interface->outputs[] = $this->binding('send', 'send', 'send');
        $this->expectException(G\Exceptions\InvalidGraph::class);
        $this->runner()->run($d, [], static fn () => self::fail('Preflight must precede execution'));
    }

    public function test_routed_error_continues_only_that_item(): void
    {
        $doc = $this->loop('[{"name":"a"},{},{"name":"b"}]');
        $extract = $this->block('extract', 'json_extract_v1');
        $extract->onError = true;
        $doc->root->nodes[] = $extract;
        $doc->root->nodes[] = $this->block('skip', 'loop_continue_v1');
        $doc->root->cables[1] = $this->wire('send', 'extract', 'document', 'send');
        $doc->root->cables[] = $this->wire('extract', 'send', 'return', 'text');
        $doc->root->cables[] = $this->wire('extract', 'skip', 'trigger', 'onError');
        self::assertSame('["a","b"]', $this->runner()->run($doc)[0]['value']);
        array_pop($doc->root->nodes);
        array_pop($doc->root->cables);
        $this->expectException(G\Exceptions\InvalidJson::class);
        $this->runner()->run($doc);
    }

    public function test_no_yield_does_not_skip_side_effects(): void
    {
        $doc = $this->loop('[1,2]');
        $doc->root->nodes[3] = $this->block('effect', 'json_encode_v1');
        $doc->root->cables[1] = $this->wire('send', 'effect', 'value', 'send');
        $seen = [];
        $results = $this->runner()->run($doc, [], static function (Frame $f) use (&$seen) {
            if ($f->id === 'effect' && $f->outputs !== null) {
                $seen[] = $f->outputs['json'];
            }
        });
        self::assertSame(['1', '2'], $seen);
        self::assertSame('[]', $results[0]['value']);
    }

    public function test_foreign_return_and_crossed_scopes_fail_preflight(): void
    {
        $doc = $this->loop('[1]');
        $doc->root->nodes[] = $this->block('other', 'for_each_v1');
        $doc->root->cables[] = $this->wire('data', 'other', 'collection', 'document');
        $doc->root->cables[] = $this->wire('send', 'other', 'return', 'send');
        try {
            $this->runner()->run($doc, [], static fn () => self::fail('Foreign return must fail preflight'));
            self::fail('Expected invalid graph');
        } catch (G\Exceptions\InvalidGraph $error) {
            self::assertStringContainsString('current iteration', $error->getMessage());
        }
        array_pop($doc->root->cables);
        $doc->root->nodes[] = $this->block('bad', 'collect_v1');
        $doc->root->cables[] = $this->wire('send', 'bad', 'a', 'send');
        $doc->root->cables[] = $this->wire('other', 'bad', 'b', 'send');
        $this->expectException(G\Exceptions\InvalidGraph::class);
        $this->expectExceptionMessage('independent iterations');
        $this->runner()->run($doc, [], static fn () => self::fail('Crossed scopes must fail preflight'));
    }

    public function test_json_object_is_not_a_collection(): void
    {
        $this->expectException(G\Exceptions\InvalidGraph::class);
        $this->expectExceptionMessage('JSON array');
        $this->runner()->run($this->loop('{"name":"one"}'));
    }

    public function test_iteration_limit_precedes_body(): void
    {
        $this->expectException(G\Exceptions\InvalidGraph::class);
        $this->expectExceptionMessage('budget');
        $this->runner()->run($this->loop('['.str_repeat('0,', 10000).'0]'), [], static function (Frame $frame) {
            self::assertNull($frame->iteration);
        });
    }
}
