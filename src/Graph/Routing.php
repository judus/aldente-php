<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Graph\Validation\TextLength;

enum Routing: string
{
    case Inputs = 'inputs';
    case Cases = 'cases';
    case Map = 'map';

    /** @return list<Route> */
    public function defaults(): array
    {
        return match ($this) {
            self::Inputs => [new Route('a', 'A'), new Route('b', 'B')],
            self::Cases => [new Route('case_a', 'Case A', 'a'), new Route('case_b', 'Case B', 'b')],
            self::Map => [new Route('row_a', 'a', 'A'), new Route('row_b', 'b', 'B')],
        };
    }

    /**
     * @param  list<object{id:string,label:string,value:string}>  $rows
     * @return list<Route>
     */
    public function read(array $rows): array
    {
        if ($this === self::Inputs && count($rows) < 2) {
            throw new InvalidGraph('At least two inputs required');
        }
        $seen = $routes = [];
        foreach ($rows as $row) {
            $key = match ($this) {
                self::Cases => $row->value,
                self::Inputs,self::Map => $row->label,
            };
            if (trim($row->label) === '' || TextLength::utf16($row->label) > 48 || TextLength::utf16($row->value) > 120 || isset($routes[$row->id]) || isset($seen[$key]) || ($this === self::Inputs && $row->value !== '')) {
                throw new InvalidGraph('Invalid or duplicate routing entry');
            }
            $seen[$key] = true;
            $routes[$row->id] = new Route($row->id, $row->label, $row->value);
        }

        return array_values($routes);
    }
}
