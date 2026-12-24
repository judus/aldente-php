<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

/** A shared socket type scoped to one node invocation. */
enum TypeVariable: string
{
    case T = '$T';
    case Collection = 'list<$T>';
    case Nested = 'list<list<$T>>';
    case ReturnValue = '$R';
    case Results = 'list<$R>';
    case Sequence = 'sequence<$T>';

    public static function collectionOf(string|self $itemType): string|self
    {
        if (is_string($itemType)) {
            return "list<$itemType>";
        }
        if ($itemType === self::ReturnValue) {
            return self::Results;
        }
        if ($itemType !== self::T) {
            throw new Exceptions\InvalidNodeSchema('Use T for a generic item type');
        }

        return self::Collection;
    }
}
