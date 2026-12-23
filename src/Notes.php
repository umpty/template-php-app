<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp;

use Umpty\TemplatePhpApp\Platform\Database;
use Umpty\TemplatePhpApp\Platform\Row;

/**
 * Every query on notes.
 */
final readonly class Notes
{
    public const int LONGEST = 500;
    private const int SHOWN = 100;

    public function __construct(private Database $database) {}

    /**
     * What is wrong with a new note, or null when it can be kept.
     */
    public static function problem(string $text): ?string
    {
        return match (true) {
            trim($text) === '' => 'Write something first.',
            mb_strlen($text) > self::LONGEST => 'Use at most ' . self::LONGEST . ' characters.',
            default => null,
        };
    }

    public function add(string $text, int $now): void
    {
        $this->database->change('INSERT INTO notes (text, created_at) VALUES (:text, :now)', ['text' => trim(mb_scrub($text)), 'now' => $now]);
    }

    /**
     * @return list<Note> the latest first
     */
    public function latest(): array
    {
        return array_map(
            static fn(Row $row): Note => new Note($row->text('text'), $row->number('created_at')),
            $this->database->rows('SELECT text, created_at FROM notes ORDER BY id DESC LIMIT :shown', ['shown' => self::SHOWN]),
        );
    }

    public function count(): int
    {
        return $this->database->row('SELECT count(*) AS count FROM notes')?->number('count') ?? 0;
    }
}
