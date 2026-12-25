<?php

declare(strict_types=1);
use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Laravel\Ai\Fields;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use PHPUnit\Framework\TestCase;

final class AiFieldsTest extends TestCase
{
    public function test_exact_fields_and_list_elements_are_enforced(): void
    {
        $fields = new Fields('{"ids":"string[]","done":"bool"}');
        $fields->validate(JsonDocument::parse('{"ids":["a"],"done":false}'));
        foreach (['{"ids":[4],"done":true}', '{"ids":[]}', '{"ids":[],"done":true,"text":"made up"}'] as $bad) {
            try {
                $fields->validate(JsonDocument::parse($bad));
                self::fail('Malformed output accepted');
            } catch (AiRequestFailed $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }
}
