<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests;

use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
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
        $content = file_get_contents($fixture . '/content.json');

        foreach (['first', 'second'] as $visit) {
            self::assertShows('Pantry', $this->site->request('GET', '/'));
            self::assertSame($content, json_encode(new Notes($this->site->database())->latest(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", $visit);
        }
        self::assertSame(array_key_last(Schema::steps()), $this->format());
        self::assertStringStartsWith('; a remark of the owner', (string) file_get_contents($this->site->directory . '/config.ini'));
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
        Database::open($path)->connection->exec('CREATE TRIGGER broken BEFORE UPDATE ON notes BEGIN SELECT RAISE(ABORT, \'no more room\'); END');
        $before = hash_file('sha256', $path);

        self::assertShows('No data was lost.', $this->site->request('GET', '/'), 503);
        self::assertSame($before, hash_file('sha256', $path));
        self::assertMatchesRegularExpression('~no more room.*backups/format-1\.sqlite~', (string) file_get_contents($this->site->directory . '/log.txt'));

        Database::open($path)->connection->exec('DROP TRIGGER broken');
        self::assertShows('Pantry', $this->site->request('GET', '/'));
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
