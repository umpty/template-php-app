<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

use Closure;
use PDO;
use Pdo\Sqlite;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * The one connection to the database.
 */
final readonly class Database
{
    private const int WAIT_SECONDS = 10;

    private function __construct(private PDO $connection) {}

    /**
     * @throws PDOException when the file cannot be opened or is not a database
     */
    public static function open(string $path): self
    {
        $connection = new Sqlite('sqlite:' . $path, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => self::WAIT_SECONDS,
        ]);
        $connection->exec('PRAGMA foreign_keys = ON');
        $connection->exec('PRAGMA trusted_schema = OFF');
        $connection->exec('PRAGMA secure_delete = ON');

        return new self($connection);
    }

    /**
     * @param literal-string                                 $query
     * @param array<non-decimal-int-string, int|string|null> $values
     *
     * @return list<Row>
     */
    public function rows(string $query, array $values = []): array
    {
        $rows = [];
        foreach ($this->each($query, $values) as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Reads one row at a time, for results that may not fit in memory.
     *
     * @param literal-string                                 $query
     * @param array<non-decimal-int-string, int|string|null> $values
     *
     * @return iterable<Row>
     */
    public function each(string $query, array $values = []): iterable
    {
        $statement = $this->execute($query, $values);
        while (is_array($columns = $statement->fetch(PDO::FETCH_ASSOC))) {
            yield new Row($columns);
        }
    }

    /**
     * @param literal-string                                 $query
     * @param array<non-decimal-int-string, int|string|null> $values
     */
    public function row(string $query, array $values = []): ?Row
    {
        return $this->rows($query, $values)[0] ?? null;
    }

    /**
     * Runs a statement that changes something and returns how many rows it touched.
     *
     * @param literal-string                                 $query
     * @param array<non-decimal-int-string, int|string|null> $values
     */
    public function change(string $query, array $values = []): int
    {
        return $this->execute($query, $values)->rowCount();
    }

    /**
     * Hands the connection to a step of the schema, which uses PDO and nothing else of the program.
     *
     * @param Closure(PDO): void $step
     */
    public function apply(Closure $step): void
    {
        $step($this->connection);
    }

    public function setFormat(int $format): void
    {
        // @phpstan-ignore disallowed.method (SQLite binds no value in a PRAGMA, and a number cannot change the statement)
        $this->connection->exec("PRAGMA user_version = {$format}");
    }

    public function lastId(): int
    {
        return (int) $this->connection->lastInsertId();
    }

    /**
     * Runs work that is stored completely or not at all. Work inside other work is part of it.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    public function transaction(Closure $work): mixed
    {
        if ($this->connection->inTransaction()) {
            return $work();
        }
        $this->connection->exec('BEGIN IMMEDIATE');
        try {
            $result = $work();
            $this->connection->exec('COMMIT');

            return $result;
        } catch (Throwable $error) {
            $this->rollBack();

            throw $error;
        }
    }

    private function rollBack(): void
    {
        try {
            $this->connection->exec('ROLLBACK');
        } catch (PDOException) {
            // SQLite has already rolled back after a full disk or an I/O error, and the first error is the one to report.
            return;
        }
    }

    /**
     * @param literal-string                                 $query
     * @param array<non-decimal-int-string, int|string|null> $values
     */
    private function execute(string $query, array $values): PDOStatement
    {
        $statement = $this->connection->prepare($query);
        if ($statement === false) {
            throw new PDOException('The query cannot be prepared');
        }
        foreach ($values as $name => $value) {
            $statement->bindValue($name, $value, match (true) {
                is_int($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            });
        }
        $statement->execute();

        return $statement;
    }
}
