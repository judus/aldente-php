<?php

declare(strict_types=1);

namespace Werft\Graph;

/** A shared socket type scoped to one node invocation. */
enum TypeVariable: string
{
    case T = '$T';
}
