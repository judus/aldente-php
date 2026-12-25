<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Documents;

use Closure;
use Illuminate\Support\Facades\Config;
use League\HTMLToMarkdown\HtmlConverter;
use Maduser\Aldente\Laravel\Exceptions\InvalidDocumentSource;

final class Sources
{
    private const LIMIT = 2097152;

    public static function file(string $name): string
    {
        $base = Config::get('aldente.document_root');
        if (! is_string($base) || $base === '' || ! is_dir($base) || ! ($root = realpath($base)) || $root === '/') {
            throw new InvalidDocumentSource('Configure a dedicated aldente.document_root directory.');
        }
        $path = realpath($root.'/'.$name);
        if (! $path || ! str_starts_with($path, $root.'/') || ! is_file($path) || ! is_readable($path)) {
            throw new InvalidDocumentSource('Choose a readable file inside the document directory.');
        }
        $data = file_get_contents($path, length: self::LIMIT + 1);
        if ($data === false || $data === '' || strlen($data) > self::LIMIT) {
            throw new InvalidDocumentSource('Use a non-empty file up to 2 MiB.');
        }

        return $data;
    }

    public static function text(string $bytes): string
    {
        if (! mb_check_encoding($bytes, 'UTF-8') || str_contains($bytes, "\0") || trim($bytes) === '' || strlen($bytes) > self::LIMIT) {
            throw new InvalidDocumentSource('Supply non-empty UTF-8 text up to 2 MiB.');
        }

        return $bytes;
    }

    public static function markdown(string $html): string
    {
        return self::text((new HtmlConverter(['header_style' => 'atx', 'strip_tags' => true, 'remove_nodes' => 'script style noscript nav iframe svg form template']))->convert(self::text($html)));
    }

    public static function fetch(string $url): string
    {
        $response = self::get($url);

        return $response['mime'] === 'text/html' ? self::markdown($response['body']) : $response['body'];
    }

    /**
     * @param  Closure(string):string  $lookup
     * @return array{host:string,ip:string}
     */
    public static function resolve(string $url, Closure $lookup): array
    {
        if (! preg_match('~\Ahttps://([a-z0-9][a-z0-9.-]*[a-z0-9])(?:[/?][^\s\\\\#]*)?\z~iD', $url, $match) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidDocumentSource('Use a direct HTTPS URL without credentials, a custom port or a fragment.');
        }
        $host = strtolower($match[1]);
        if (filter_var($host, FILTER_VALIDATE_IP) || ! preg_match('/\.[a-z]{2,}$/D', $host)) {
            throw new InvalidDocumentSource('Use an HTTPS URL with a DNS hostname.');
        }
        $ip = $lookup($host);
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
            throw new InvalidDocumentSource('The hostname must resolve to a public IPv4 address.');
        }

        return ['host' => $host, 'ip' => $ip];
    }

    /** @return array{mime:string,body:string}
     * No proxy, credentials or redirects. Pin a public address for the lifetime of the transfer. */
    public static function get(string $url): array
    {
        if (! function_exists('curl_init')) {
            throw new InvalidDocumentSource('Enable PHP cURL for web documents.');
        }
        ['host' => $host, 'ip' => $ip] = self::resolve($url, gethostbyname(...));
        $version = curl_version()['version'] ?? null;
        if (! is_string($version) || $version === '') {
            throw new InvalidDocumentSource('Could not identify the installed cURL version.');
        }
        $handle = curl_init($url);
        if (! $handle) {
            throw new InvalidDocumentSource('Could not start request.');
        }
        $body = '';
        if (! curl_setopt_array($handle, [
            CURLOPT_USERAGENT => 'curl/'.$version,
            CURLOPT_RESOLVE => ["$host:443:$ip"], CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_WRITEFUNCTION => static function (\CurlHandle $request, string $part) use (&$body): int {
                if (strlen($body) + strlen($part) > self::LIMIT) {
                    return 0;
                }
                $body .= $part;

                return strlen($part);
            }, ])) {
            throw new InvalidDocumentSource('Failed to configure HTTPS transport.');
        }
        if (curl_exec($handle) !== true || curl_getinfo($handle, CURLINFO_HTTP_CODE) !== 200) {
            throw new InvalidDocumentSource('Fetch failed. Use a direct, public HTTP 200 response up to 2 MiB.');
        }
        $mime = curl_getinfo($handle, CURLINFO_CONTENT_TYPE);

        $type = is_string($mime) ? strtolower(trim(explode(';', $mime)[0])) : '';
        if (! in_array($type, ['text/plain', 'application/json', 'text/html'], true)) {
            throw new InvalidDocumentSource('Expected HTML, JSON or plain text.');
        }

        return ['body' => self::text($body), 'mime' => $type];
    }
}
