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

    public function test_public_sites_need_no_per_host_configuration(): void
    {
        foreach (['jobs.example', 'careers.other.example'] as $host) {
            $address = Sources::resolve("https://$host/job/4524?lang=en", static function (string $name) use ($host): string {
                self::assertSame($host, $name);

                return '1.1.1.1';
            });
            self::assertSame(['host' => $host, 'ip' => '1.1.1.1'], $address);
        }
    }

    public function test_non_public_and_unresolved_destinations_are_rejected(): void
    {
        foreach (['127.0.0.1', '10.0.0.1', '169.254.169.254', 'jobs.example'] as $address) {
            try {
                Sources::resolve('https://jobs.example', static fn (string $host): string => $address);
                self::fail('Non-public address accepted');
            } catch (InvalidDocumentSource $error) {
                self::assertStringContainsString('public IPv4', $error->getMessage());
            }
        }
    }

    public function test_source_boundaries_are_explicit(): void
    {
        config(['aldente.document_root' => __DIR__]);
        self::assertSame(file_get_contents(__FILE__), Sources::file('SourcesTest.php'));
        foreach (['http://jobs.example', 'https://jobs.example:443', 'https://jobs.example@localhost', 'https://jobs.example#fragment', 'file:///tmp/x', 'https://127.0.0.1'] as $url) {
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
