<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Ai;

use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;

/** The first vector represents the query. Subsequent vectors retain source order. */
final readonly class EmbeddingIndex
{
    /** @param list<string> $texts
     * @param  array<int,array<float>>  $vectors
     */
    public function __construct(private array $texts, private array $vectors)
    {
        if (count($vectors) !== count($texts) + 1 || ! array_is_list($vectors) || ! $vectors[0]) {
            throw new AiRequestFailed('Missing embedding vectors.');
        }
        foreach ($vectors as $vector) {
            if (! array_is_list($vector) || count($vector) !== count($vectors[0]) || self::dot($vector, $vector) <= 0) {
                throw new AiRequestFailed('Invalid embedding dimensions or magnitude.');
            }
        }
    }

    /** @param array<float> $a
     * @param array<float> $b */
    private static function dot(array $a, array $b): float
    {
        $total = 0.0;
        foreach ($a as $i => $v) {
            $total += $v * $b[$i];
        }
        if (! is_finite($total)) {
            throw new AiRequestFailed('Non-finite embedding.');
        }

        return $total;
    }

    /** @return list<array{index:int,text:string,score:float}> */
    public function nearest(int $limit): array
    {
        $q = $this->vectors[0];
        $matches = [];
        foreach ($this->texts as $index => $text) {
            $v = $this->vectors[$index + 1];
            $score = self::dot($v, $q) / (sqrt(self::dot($q, $q)) * sqrt(self::dot($v, $v)));
            $matches[] = compact('index', 'text', 'score');
        }
        usort($matches, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($matches, 0, $limit);
    }
}
