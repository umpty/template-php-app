<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests;

use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Umpty\TemplatePhpApp\Note;
use Umpty\TemplatePhpApp\Notes;
use Umpty\TemplatePhpApp\Platform\Database;
use Umpty\TemplatePhpApp\Schema;

/**
 * Installations of every format before this one, as they were left by the version that made them.
 */
#[CoversNamespace('Umpty\TemplatePhpApp')]
final class UpgradeTest extends SiteTestCase
{
    #[DataProvider('fixtures')]
    public function testKeepsEverythingOfAnEarlierFormat(string $fixture): void
    {
        $this->install($fixture);
        $content = (string) file_get_contents($fixture . '/content.json');

        foreach (['first', 'second'] as $visit) {
            self::assertShows('Pantry', $this->site->request('GET', '/'));
            self::assertKept($content, new Notes($this->site->database())->latest(), $visit);
        }
        self::assertSame(array_key_last(Schema::steps()), $this->format());
        $settings = (string) file_get_contents($this->site->directory . '/config.ini');
        self::assertStringStartsWith('; a remark of the owner', $settings);
        self::assertSame([1, 1], [substr_count($settings, 'title = "Pantry"'), substr_count($settings, "\nproxy = \"\"\n")]);
        self::assertFileDoesNotExist($this->site->directory . '/log.txt');
    }

    /**
     * @return non-empty-list<array{string}>
     */
    public static function fixtures(): array
    {
        $fixtures = [];
        $directories = glob(__DIR__ . '/fixtures/format-*');
        foreach ($directories === false ? [] : $directories as $directory) {
            $fixtures[] = [$directory];
        }

        return $fixtures === [] ? throw new RuntimeException('There are no fixtures') : $fixtures;
    }

    public function testHasAFixtureOfEveryEarlierFormat(): void
    {
        $missing = array_filter(array_slice(array_keys(Schema::steps()), 0, -1), static fn(int $format): bool => !is_dir(__DIR__ . "/fixtures/format-{$format}"));

        self::assertSame([], $missing, 'No fixture of format ' . implode(', ', $missing) . '. Run `make fixture` in a checkout of the release that wrote it, and copy the result.');
    }

    public function testCopiesTheDataBeforeItChangesIt(): void
    {
        $this->install(self::fixtures()[0][0]);
        $before = $this->format();

        $this->site->request('GET', '/');

        $backup = $this->site->directory . "/backups/format-{$before}.sqlite";
        self::assertSame(0o600, (int) fileperms($backup) & 0o777);
        self::assertNotSame($before, $this->format());
        rename($backup, $this->site->directory . '/data.sqlite');
        self::assertSame($before, $this->format());
        self::assertShows('Pantry', $this->site->request('GET', '/'));
    }

    public function testAStepThatFailsChangesNothingAndCanBeRepeated(): void
    {
        $this->install(self::fixtures()[0][0]);
        $path = $this->site->directory . '/data.sqlite';
        Database::open($path)->change('CREATE TRIGGER broken BEFORE UPDATE ON notes BEGIN SELECT RAISE(ABORT, \'no more room\'); END');
        $before = hash_file('sha256', $path);

        self::assertShows('No data was lost.', $this->site->request('GET', '/'), 503);
        self::assertSame($before, hash_file('sha256', $path));
        self::assertMatchesRegularExpression('~no more room.*backups/format-1\.sqlite~', (string) file_get_contents($this->site->directory . '/log.txt'));

        Database::open($path)->change('DROP TRIGGER broken');
        self::assertShows('Pantry', $this->site->request('GET', '/'));
    }

    /**
     * Compares only what the earlier format had, so that a new field needs no new content for it.
     *
     * @param list<Note> $notes
     */
    private static function assertKept(string $content, array $notes, string $message): void
    {
        $kept = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        $found = json_decode(json_encode($notes, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($kept);
        self::assertIsArray($found);
        self::assertSameSize($kept, $found, $message);
        foreach ($kept as $number => $note) {
            $now = $found[$number] ?? null;
            self::assertIsArray($note);
            self::assertIsArray($now);
            self::assertSame($note, array_intersect_key($now, $note), $message);
        }
    }

    private function install(string $fixture): void
    {
        rmdir($this->site->directory);
        Site::copy($fixture, $this->site->directory);
        unlink($this->site->directory . '/content.json');
    }

    private function format(): ?int
    {
        return Database::open($this->site->directory . '/data.sqlite')->row('PRAGMA user_version')?->number('user_version');
    }
}
