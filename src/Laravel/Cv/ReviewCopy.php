<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Cv;

final readonly class ReviewCopy
{
    public function __construct(public Draft $draft, public Proof $proof) {}
}
