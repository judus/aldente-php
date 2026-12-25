<?php

declare(strict_types=1);

use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Laravel\Cv\EditorialPolicy;
use Maduser\Aldente\Laravel\Cv\Selection;
use Maduser\Aldente\Laravel\Cv\SourceBook;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CvPolicyTest extends TestCase
{
    private function source(string $sections): SourceBook
    {
        return new SourceBook(JsonDocument::parse(<<<'JSON'
        {
          "schema_version":6,"document_type":"CV",
          "person":{"name":"Mira","title":"Engineer","contact":{"email":"mira@example.org"}},
          "experience_and_focus":["Original intro"],"technical_stack":{"languages":["PHP"]},
          "about_me":["Sailing"],
          "projects":{"personal":[{"name":"Radio","description":"First"}],
                      "professional":[{"name":"Buoy","description":"Second","variants":["Short"]},
                                      {"name":"Chart","description":"Third"}]},
          "employment_history":[{"role":"Engineer","employer":"North","from":"2022","responsibilities":["Build"]},
                                {"role":"Assistant","employer":"South","from":"2017","responsibilities":["Test"]}]
        }
        JSON), $sections);
    }

    public function test_only_unlocked_choices_reach_the_model_and_user_order_survives_export(): void
    {
        $book = $this->source('["tech-stack","intro text"]');
        $policy = new EditorialPolicy(4, 5, true, true, true, null);
        self::assertSame(['profile', 'projects'], array_keys($policy->fields($book)->types));
        self::assertFalse($policy->accepts(3));
        self::assertTrue($policy->accepts(5));
        self::assertFalse($policy->accepts(6));
        $selection = new Selection($book, JsonDocument::parse('{"profile":"profile-0","projects":["professional-1-0","professional-0-1"]}'), $policy);
        self::assertSame(['tech-stack', 'intro text'], $selection->editionData()['profile_sections']);
        self::assertSame('Chart', $selection->edition->at('/projects/professional/0/name'));
        self::assertSame('Short', $selection->edition->at('/projects/professional/1/description'));
        self::assertSame('Radio', $selection->edition->at('/projects/personal/0/name'));
        self::assertSame(['job-0', 'job-1'], $selection->employment);
        self::assertSame('South', $selection->edition->at('/employment_history/1/employer'));
        self::assertSame(43, $selection->margin);
        self::assertStringNotContainsString('Sailing', $selection->edition->encode());
        self::assertStringNotContainsString('Sailing', $book->catalogue()->encode());
    }

    /** @return list<array{string}> */
    public static function invalidSections(): array
    {
        return [['[]'], ['{}'], ['["tech-stack","tech-stack"]'], ['["Unknown"]'], ['["Languages"]'], ['[12]']];
    }

    #[DataProvider('invalidSections')]
    public function test_reject_invalid_or_unavailable_sections(string $sections): void
    {
        $this->expectException(InvalidEdition::class);
        $this->source($sections);
    }

    public function test_page_range_must_be_possible(): void
    {
        $this->expectException(InvalidEdition::class);
        new EditorialPolicy(5, 2, true, true, true, null);
    }
}
