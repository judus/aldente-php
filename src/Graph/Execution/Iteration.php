<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Execution;

final readonly class Iteration
{
    public function __construct(public string $send, public int $index, public int $count, public string|bool|float|int|object $item, public ?self $parent = null) {}

    /** @return array<string,string> */
    public function progress(): array
    {
        $positions = [];
        for ($cursor = $this; $cursor; $cursor = $cursor->parent) {
            $positions[$cursor->send] = ($cursor->index + 1).' / '.$cursor->count;
        }

        return $positions;
    }
}
