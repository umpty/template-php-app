<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp;

use Closure;
use PDO;

/**
 * Every step from one format of the database to the next. A step that was released never changes.
 *
 * A step uses PDO and nothing else of the program: what it does may not depend on the version the rest has.
 */
final class Schema
{
    /**
     * @return non-empty-array<int, Closure(PDO): void>
     */
    public static function steps(): array
    {
        return [
            1 => self::notes(...),
            2 => self::momentsAsNumbers(...),
        ];
    }

    private static function notes(PDO $database): void
    {
        $database->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY, text TEXT NOT NULL, created TEXT NOT NULL)');
    }

    private static function momentsAsNumbers(PDO $database): void
    {
        $database->exec(<<<'SQL'
            ALTER TABLE notes ADD COLUMN created_at INTEGER NOT NULL DEFAULT 0;
            UPDATE notes SET created_at = unixepoch(created);
            ALTER TABLE notes DROP COLUMN created;
            SQL);
    }
}
