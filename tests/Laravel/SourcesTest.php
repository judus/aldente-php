<?php

declare(strict_types=1);
use Maduser\Aldente\Laravel\Documents\Sources;
use Maduser\Aldente\Laravel\Exceptions\InvalidDocumentSource;
use Orchestra\Testbench\TestCase;

final class SourcesTest extends TestCase
{
    public function test_extracts_text_and_filters_non_content(): void
    {
        self::assertSame("## Opening\n\nDeveloper", Sources::markdown('<nav>Ignore</nav><h2>Opening</h2><script>Ignore</script><p>Developer</p>'));
    }

    public function test_source_boundaries_are_explicit(): void
    {
        config(['aldente.document_root' => __DIR__, 'aldente.web_hosts' => ['jobs.example']]);
        self::assertSame(file_get_contents(__FILE__), Sources::file('SourcesTest.php'));
        foreach (['http://jobs.example', 'https://jobs.example:443', 'https://jobs.example@localhost', 'https://jobs.example.evil', 'file:///tmp/x', 'https://127.0.0.1'] as $url) {
            try {
                Sources::fetch($url);
                self::fail('Bad URL accepted');
            } catch (InvalidDocumentSource $e) {
                self::assertStringContainsString('HTTPS', $e->getMessage());
            }
        }
        $this->expectException(InvalidDocumentSource::class);
        Sources::file('../../composer.json');
    }
}
