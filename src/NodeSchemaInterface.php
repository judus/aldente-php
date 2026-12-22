<?php

declare(strict_types=1);

namespace Werft\Graph;

interface NodeSchemaInterface
{
    public function type(): string;

    public function name(): string;

    public function category(): string;

    /** @return list<Input> */
    public function inputs(): array;

    /** @return list<UI\Element> */
    public function controls(): array;

    /** @return list<Output> */
    public function outputs(): array;
}
