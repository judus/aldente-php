<?php

declare(strict_types=1);

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Graph\Execution\ExecutionContext;
use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Graph\Nodes;
use Maduser\Aldente\UI;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/WorkflowFixtures.php';

final class JsonTest extends TestCase
{
    use WorkflowFixtures;

    public function test_document_and_extracted_subtree_travel_on_typed_sockets(): void
    {
        $registry = new G\Catalog\Registry([Nodes\Json\JsonDecode::class, Nodes\Json\JsonExtract::class, Nodes\Json\JsonEncode::class]);
        $runner = new G\Execution\Runner(new G\Compilation\Compiler($registry), static fn (string $class) => new $class);
        $text = str_repeat('🌊', 200);
        $doc = $this->doc([
            $this->block('a', 'json_decode_v1', ['json' => '{"a/b":[{"~key":"'.$text.'"}]}']),
            $this->block('b', 'json_extract_v1', ['pointer' => '/a~1b/0/~0key']),
            $this->block('c', 'json_encode_v1'),
        ], [$this->wire('a', 'b', 'document', 'document'), $this->wire('b', 'c', 'value', 'value')], outputs: [
            $this->binding('raw', 'b', 'text'), $this->binding('encoded', 'c', 'json'),
        ]);
        self::assertSame([$text, '"'.$text.'"'], array_column($runner->run($doc), 'value'));
    }

    public function test_empty_objects_null_and_arrays_keep_their_shape(): void
    {
        $json = '[{},[],null,false,0,1.0,{"0":"x"}]';
        $doc = JsonDocument::parse($json);
        self::assertSame($json, $doc->encode());
        self::assertNull($doc->at('/2'));
        self::assertSame('x', $doc->at('/6/0'));
        self::assertSame('9223372036854775808', JsonDocument::parse('9223372036854775808')->at(''));
        foreach (['/7', '/01', 'missing', '/~2', '/2/b'] as $bad) {
            try {
                $doc->at($bad);
                self::fail('Invalid pointer accepted');
            } catch (G\Exceptions\InvalidJson $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
        $this->expectException(G\Exceptions\InvalidJson::class);
        JsonDocument::parse('{');
    }

    public function test_encoding_objects_requires_an_explicit_export_contract(): void
    {
        $contact = new class implements JsonSerializable
        {
            public string $secret = 'private';

            public function jsonSerialize(): mixed
            {
                return ['name' => 'Ada'];
            }
        };
        $encode = new Nodes\Json\JsonEncode;
        $ctx = new ExecutionContext('a', ['value' => new G\ValueList([$contact, false]), 'pretty' => false], ['value']);
        self::assertSame('[{"name":"Ada"},false]', $encode->execute($ctx)['json']);
        $this->expectException(G\Exceptions\InvalidJson::class);
        $encode->execute(new ExecutionContext('a', ['value' => (object) ['secret' => 'private'], 'pretty' => false], ['value']));
    }

    public function test_unreadable_object_keys_fail_during_encoding(): void
    {
        $this->expectException(G\Exceptions\InvalidJson::class);
        JsonDocument::fromValue(["\0invalid" => true]);
    }

    public function test_text_fields_enforce_their_own_utf16_limit(): void
    {
        $field = new UI\TextInput('prompt', '', maxLength: 512);
        $text = str_repeat('🌊', 256);
        self::assertSame(512, $field->spec()['maxLength']);
        self::assertSame($text, $field->read($text, 'a'));
        $this->expectException(G\Exceptions\InvalidControl::class);
        $field->read($text.'!', 'a');
    }
}
