<?php

declare(strict_types=1);

use Maduser\Aldente\Graph\Exceptions\InvalidControl;
use Maduser\Aldente\Graph\Exceptions\InvalidNodeSchema;
use Maduser\Aldente\UI\ColorInput;
use Maduser\Aldente\UI\LineInput;
use Maduser\Aldente\UI\TextInput;
use PHPUnit\Framework\TestCase;

final class ControlTest extends TestCase
{
    public function test_single_line_fields_validate_wired_values_and_defaults(): void
    {
        $line = new LineInput('path', 'file', connectable: true, maxLength: 4);
        self::assertSame('line', $line->spec()['kind']);
        self::assertSame('🌊🌊', $line->read('🌊🌊', 'n'));
        self::assertSame("a\nb", (new TextInput('text', ''))->read("a\nb", 'n'));
        foreach (["a\nb", "c\r", '🌊🌊a'] as $value) {
            try {
                $line->read($value, 'n');
                self::fail('Invalid line accepted.');
            } catch (InvalidControl $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
        $this->expectException(InvalidNodeSchema::class);
        new LineInput('name', "\n");
    }

    public function test_color_fields_accept_only_six_hex_digits_with_a_hash(): void
    {
        $color = new ColorInput('ink', '#123ABC', connectable: true);
        self::assertSame('color', $color->spec()['kind']);
        self::assertSame('#fEd0A1', $color->read('#fEd0A1', 'n'));
        foreach (['blue', '#fff', '#g00000', '#abcdef00', "#123abc\n"] as $value) {
            try {
                $color->read($value, 'n');
                self::fail('Invalid color accepted.');
            } catch (InvalidControl $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
        $this->expectException(InvalidNodeSchema::class);
        new ColorInput('ink', 'red');
    }
}
