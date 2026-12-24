<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Services;

use Exception;
use Maduser\Aldente\Graph\Exceptions\InvalidJson;
use Maduser\Aldente\Graph\JsonDocument;
use Maduser\Aldente\Laravel\Exceptions\DatabaseQueryFailed;
use SQLite3;
use SQLite3Result;
use SQLite3Stmt;

final class SqliteQuery
{
    /** @return array{rows:JsonDocument,count:int,changes:int} */
    public function execute(string $connection, string $sql, string $bindings): array
    {
        $profile = Profiles::Databases->resolve($connection);
        $path = $profile['path'] ?? null;
        $writable = array_key_exists('writable', $profile) ? $profile['writable'] : false;
        if (! is_string($path) || ! str_starts_with($path, '/') || ! is_bool($writable) || ! extension_loaded('sqlite3')) {
            throw new DatabaseQueryFailed('Configure SQLite3, an absolute database path and a boolean writable flag on the server.');
        }
        if (trim($sql) === '' || str_contains($sql, "\0")) {
            throw new DatabaseQueryFailed('Enter one SQLite statement.');
        }
        $parameters = JsonDocument::parse($bindings)->jsonSerialize();
        if (! is_array($parameters) && ! $parameters instanceof \stdClass) {
            throw new DatabaseQueryFailed('Use a JSON array for ? placeholders or an object for :name placeholders.');
        }
        try {
            $db = new SQLite3($path, $writable ? SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE : SQLITE3_OPEN_READONLY);
            $db->enableExceptions(true);
            $db->busyTimeout(3000);
            if ($writable) {
                $db->exec('BEGIN');
            }
            $db->setAuthorizer(static function (int $action, ?string $first, ?string $second) use ($writable): int {
                $allowed = match ($action) {
                    SQLite3::SELECT, SQLite3::READ, SQLite3::RECURSIVE => true,
                    SQLite3::FUNCTION => ! in_array(strtolower((string) $second), ['load_extension', 'readfile', 'writefile'], true),
                    SQLite3::CREATE_TABLE, SQLite3::CREATE_INDEX, SQLite3::REINDEX, SQLite3::INSERT, SQLite3::UPDATE,
                    SQLite3::DELETE, SQLite3::DROP_TABLE, SQLite3::DROP_INDEX => $writable,
                    default => false,
                };

                return $allowed ? SQLite3::OK : SQLite3::DENY;
            });
            $statement = $db->prepare($sql);
            if (! $statement || trim((string) $statement->getSQL()) !== trim($sql)) {
                throw new DatabaseQueryFailed('Run exactly one SQL statement per node.');
            }
            $this->bind($statement, $parameters);
            $read = $statement->readOnly();
            $result = $statement->execute();
            if (! $result || (! $read && $result->numColumns() > 0)) {
                throw new DatabaseQueryFailed('Use a separate SELECT instead of RETURNING.');
            }
            // PHP SQLite3 can execute a write twice if the result is fetched.
            $rows = $read ? $this->rows($result) : [];
            $result->finalize();
            $statement->close();
            $output = ['rows' => JsonDocument::fromValue($rows), 'count' => count($rows), 'changes' => $db->changes()];
            if ($writable) {
                $db->setAuthorizer(null);
                $db->exec('COMMIT');
            }

            return $output;
        } catch (DatabaseQueryFailed $e) {
            throw $e;
        } catch (InvalidJson) {
            throw new DatabaseQueryFailed('Return UTF-8 text, finite numbers or null. Encode binary data before selecting it.');
        } catch (Exception) {
            $hint = match (isset($db) ? $db->lastErrorCode() : null) {
                null => 'Check the selected database path and permissions on the server.',
                5, 6 => 'Database is busy. Check for another writer before retrying.',
                19 => 'A constraint failed. Check the values and unique keys.',
                23 => $writable ? 'This SQL operation is disabled. Use a single query, table or index statement.' : 'Use SELECT on a read-only profile.',
                default => 'Check the statement, column names and parameter bindings.',
            };
            throw new DatabaseQueryFailed("SQLite query failed. $hint");
        } finally {
            if (isset($db)) {
                $db->close();
            }
        }
    }

    /** @param array<array-key,mixed>|\stdClass $parameters */
    private function bind(SQLite3Stmt $statement, array|\stdClass $parameters): void
    {
        $values = is_array($parameters) ? $parameters : get_object_vars($parameters);
        if (count($values) !== $statement->paramCount()) {
            throw new DatabaseQueryFailed('The number of bindings must match the SQL placeholders.');
        }
        foreach ($values as $name => $value) {
            if (is_array($parameters) && is_int($name)) {
                $key = $name + 1;
            } elseif (is_string($name) && preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/D', $name)) {
                $key = ':'.$name;
            } else {
                throw new DatabaseQueryFailed('Use simple placeholder names without a leading colon.');
            }
            $type = match (true) {
                $value === null => SQLITE3_NULL,
                is_bool($value), is_int($value) => SQLITE3_INTEGER,
                is_float($value) => SQLITE3_FLOAT,
                is_string($value) => SQLITE3_TEXT,
                default => throw new DatabaseQueryFailed('SQL bindings must be scalar values or null.'),
            };
            if (! $statement->bindValue($key, $value, $type)) {
                throw new DatabaseQueryFailed('Check the placeholder names in SQL and bindings.');
            }
        }
    }

    /** @return list<\stdClass> */
    private function rows(SQLite3Result $result): array
    {
        $names = [];
        for ($i = 0; $i < $result->numColumns(); $i++) {
            $name = $result->columnName($i);
            if ($name === false || in_array($name, $names, true)) {
                throw new DatabaseQueryFailed('Give each result column a unique alias.');
            }
            $names[] = $name;
        }
        $rows = [];
        $remaining = 1048576;
        while ($row = $result->fetchArray(SQLITE3_NUM)) {
            foreach ($names as $index => $_) {
                if ($result->columnType($index) === SQLITE3_BLOB) {
                    throw new DatabaseQueryFailed('Convert binary data to text before returning it.');
                }
            }
            $record = (object) array_combine($names, $row);
            if (count($rows) >= 1000 || ($remaining -= strlen(JsonDocument::fromValue($record)->encode()) + 1) < 1) {
                throw new DatabaseQueryFailed('Limit the query to 1000 rows and 1 MiB.');
            }
            $rows[] = $record;
        }

        return $rows;
    }
}
