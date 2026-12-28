<?php

declare(strict_types=1);

namespace Crema\Erp\Persistence;

/** A thin layer over PDO. Writes take the SQLite write lock up front, so rules are checked on current data. */
final class Database
{
    private \PDO $pdo;

    private int $depth = 0;

    public function __construct(string $path)
    {
        $this->pdo = new \PDO("sqlite:{$path}", options: [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $this->pdo->exec('PRAGMA busy_timeout = 5000');
        $this->pdo->exec('PRAGMA journal_mode = WAL');
        $this->pdo->exec('PRAGMA synchronous = NORMAL');
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->pdo->exec((string) file_get_contents(__DIR__.'/schema.sql'));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function transaction(callable $work): mixed
    {
        if ($this->depth > 0) {
            return $work();
        }

        $this->pdo->exec('BEGIN IMMEDIATE');
        $this->depth++;

        try {
            $result = $work();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $error) {
            $this->pdo->exec('ROLLBACK');

            throw $error;
        } finally {
            $this->depth--;
        }
    }

    /**
     * @param  array<int|string, string|int|null>  $parameters
     * @return list<array<string, string|null>>
     */
    public function all(string $sql, array $parameters = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        $rows = [];

        while (is_array($row = $statement->fetch())) {
            $clean = [];
            foreach ($row as $column => $value) {
                $clean[(string) $column] = is_scalar($value) ? (string) $value : null;
            }
            $rows[] = $clean;
        }

        return $rows;
    }

    /**
     * @param  array<int|string, string|int|null>  $parameters
     * @return array<string, string|null>|null
     */
    public function first(string $sql, array $parameters = []): ?array
    {
        return $this->all($sql, $parameters)[0] ?? null;
    }

    /** @param array<int|string, string|int|null> $parameters */
    public function value(string $sql, array $parameters = []): ?string
    {
        $row = $this->first($sql, $parameters);

        return $row === null ? null : ($row[array_key_first($row) ?? ''] ?? null);
    }

    /** @param array<int|string, string|int|null> $parameters */
    public function run(string $sql, array $parameters = []): int
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->rowCount();
    }

    /** @param array<string, string|int|null> $values */
    public function insert(string $table, array $values): void
    {
        $this->run(sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table, implode(', ', array_keys($values)), implode(', ', array_fill(0, count($values), '?')),
        ), array_values($values));
    }
}
