<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests\Platform;

use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Umpty\TemplatePhpApp\Platform\Installation;
use Umpty\TemplatePhpApp\Platform\Log;
use Umpty\TemplatePhpApp\Platform\Settings;
use Umpty\TemplatePhpApp\Platform\Unavailable;
use Umpty\TemplatePhpApp\Schema;
use Umpty\TemplatePhpApp\Tests\FullDisk;
use Umpty\TemplatePhpApp\Tests\SiteTestCase;
use Umpty\TemplatePhpApp\Version;

#[CoversNamespace('Umpty\TemplatePhpApp')]
final class InstallationTest extends SiteTestCase
{
    public function testCreatesEverythingForItsOwnerOnly(): void
    {
        rmdir($this->site->directory);

        $this->site->request('GET', '/');

        foreach (['' => 0o700, '/backups' => 0o700, '/config.ini' => 0o600, '/data.sqlite' => 0o600] as $path => $mode) {
            self::assertSame($mode, (int) fileperms($this->site->directory . $path) & 0o777, $path);
        }
        self::assertSame([], glob($this->site->directory . '/backups/*'));
    }

    /**
     * @param literal-string $change
     */
    #[DataProvider('newerData')]
    public function testRefusesDataOfANewerVersionAndLeavesItAlone(string $change, string $needed): void
    {
        $this->site->request('GET', '/');
        $path = $this->site->directory . '/data.sqlite';
        $database = $this->site->database();
        $database->change($change);
        $database->setFormat(99);
        unset($database);
        $before = hash_file('sha256', $path);

        self::assertShows("It needs {$needed}", $this->site->request('GET', '/'), 503);
        self::assertSame($before, hash_file('sha256', $path));
    }

    /**
     * @return array<non-decimal-int-string, array{literal-string, string}>
     */
    public static function newerData(): array
    {
        return [
            'that says by which' => ["UPDATE facts SET value = '9.1.0'", 'version 9.1.0 or newer'],
            'that does not' => ['DROP TABLE facts', 'a newer version'],
        ];
    }

    public function testSaysThatTheDataIsNotADatabase(): void
    {
        file_put_contents($this->site->directory . '/data.sqlite', str_repeat('not a database ', 100));

        self::assertShows('The data cannot be opened.', $this->site->request('GET', '/'), 503);
        self::assertStringContainsString('not a database', (string) file_get_contents($this->site->directory . '/log.txt'));
    }

    #[TestWith(['/lock'], 'that is running')]
    #[TestWith(['/lock-entrance'], 'that waits for its turn')]
    public function testWaitsForAnUpdateAndThenAsksToComeBack(string $file): void
    {
        $this->site->request('GET', '/');
        $lock = fopen($this->site->directory . $file, 'c');
        self::assertIsResource($lock);
        flock($lock, LOCK_EX);

        $page = $this->site->request('GET', '/');

        self::assertShows('Back in a moment', $page, 503);
        self::assertSame(['2', '2'], [$page->headers['Retry-After'] ?? null, $page->headers['Refresh'] ?? null]);
        self::assertArrayNotHasKey('Refresh', $this->site->request('POST', '/', ['text' => 'x'])->headers);
        flock($lock, LOCK_UN);
        self::assertSame(200, $this->site->request('GET', '/')->status);
    }

    #[DataProvider('permissions')]
    public function testSaysThatItCannotWrite(string $path, int $mode, string $reason): void
    {
        $this->site->request('GET', '/');
        $path = $this->site->directory . $path;
        chmod($path, $mode);
        try {
            if (is_writable($path) && is_readable($path)) {
                self::fail('Run the tests as a user that permissions apply to, not as root.');
            }
            self::assertShows($reason, $this->site->request('GET', '/'), 503);
        } finally {
            chmod($path, 0o700);
        }
    }

    /**
     * @return array<non-decimal-int-string, array{string, int, string}>
     */
    public static function permissions(): array
    {
        return [
            'directory' => ['', 0o500, 'PHP cannot write to the directory var.'],
            'lock' => ['/lock', 0o400, 'PHP cannot write to the files in the directory var.'],
            'settings' => ['/config.ini', 0o000, 'The settings in config.ini cannot be read.'],
        ];
    }

    public function testSaysThatTheDirectoryCannotBeCreated(): void
    {
        rmdir($this->site->directory);
        chmod($this->site->root, 0o500);
        try {
            self::assertShows('The directory var cannot be created.', $this->site->request('GET', '/'), 503);
        } finally {
            chmod($this->site->root, 0o700);
        }
    }

    public function testRenamesASettingAndLeavesTheRestAsItIs(): void
    {
        $path = $this->site->directory . '/config.ini';
        file_put_contents($path, "; old = 1\r\n  old=7 ; ours\r\nother = old\r\n");

        self::assertSame(['new' => '7', 'other' => 'old'], $this->settings()->read());
        self::assertSame("; old = 1\r\n  new=7 ; ours\r\nother = old\r\n", file_get_contents($path));
    }

    public function testWarnsOnceAboutASettingThatDoesNotExist(): void
    {
        file_put_contents($this->site->directory . '/config.ini', "colour = x\n");

        $this->settings()->read();
        $this->settings()->read();

        self::assertSame(1, substr_count((string) file_get_contents($this->site->root . '/log.txt'), 'does not exist: colour'));
    }

    public function testPrefersTheCurrentNameOfASetting(): void
    {
        file_put_contents($this->site->directory . '/config.ini', "old = 7\nnew = 8\n");

        self::assertSame(['old' => '7', 'new' => '8'], $this->settings()->read());
    }

    public function testUsesTheOldNameOfASettingWhenTheFileCannotBeChanged(): void
    {
        $path = $this->site->directory . '/config.ini';
        file_put_contents($path, "old = 7\n");
        chmod($this->site->directory, 0o500);
        try {
            self::assertSame(['new' => '7'], $this->settings()->read());
        } finally {
            chmod($this->site->directory, 0o700);
        }
        self::assertSame("old = 7\n", file_get_contents($path));
        self::assertStringContainsString('cannot be changed', (string) file_get_contents($this->site->root . '/log.txt'));
    }

    public function testTheLogStaysSmallAndOnOneLine(): void
    {
        $path = $this->site->directory . '/log.txt';
        file_put_contents($path, str_repeat('x', 1048577));

        new Log($path)->warning("one\nline");

        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ warning one line\n$/', (string) file_get_contents($path));
        self::assertFileExists($path . '.old');
    }

    public function testAddsANewSettingAndKeepsWhatTheOwnerWrote(): void
    {
        $path = $this->site->directory . '/config.ini';
        $settings = new Settings($path, "; A remark.\n\n; About one.\none = 1\n\n; About two,\n; in two lines.\ntwo = \"b\"\n\n; About three.\nthree = 3\n", [], new Log($this->site->root . '/log.txt'));
        file_put_contents($path, "; mine\none = 9\n;three = 4");

        self::assertSame(['one' => '9', 'two' => 'b'], $settings->read());
        self::assertSame(['one' => '9', 'two' => 'b'], $settings->read());
        self::assertSame("; mine\none = 9\n;three = 4\n\n; About two,\n; in two lines.\ntwo = \"b\"\n", file_get_contents($path));
    }

    public function testLeavesNoFileBehindWhenTheDiskIsFull(): void
    {
        $settings = new Settings(FullDisk::at($this->site->directory . '/config.ini'), "one = 1\n", [], new Log($this->site->root . '/log.txt'));

        try {
            $settings->read();
            self::fail('The settings were written.');
        } catch (Unavailable $error) {
            self::assertSame('The settings in config.ini cannot be written. Check the free space.', $error->getMessage());
        }
        self::assertSame([], glob($this->site->directory . '/*'));
    }

    public function testWritesToTheLogOfTheServerWhenTheDiskIsFull(): void
    {
        $server = $this->site->root . '/server.log';
        ini_set('error_log', $server);
        try {
            new Log(FullDisk::at($this->site->directory . '/log.txt'))->error('no room');
        } finally {
            ini_restore('error_log');
        }

        self::assertStringContainsString('error no room', (string) file_get_contents($server));
        self::assertSame(0o600, (int) fileperms($this->site->directory . '/log.txt') & 0o777);
    }

    public function testNamesTheExtensionThatPhpLacks(): void
    {
        $installation = new Installation($this->site->directory, Version::CURRENT, '', [], Schema::steps(), ['pdo_sqlite', 'not there', 'nor this']);

        $this->expectExceptionObject(new Unavailable('PHP on this server lacks an extension that the program needs: not there, nor this.'));

        $installation->open();
    }

    private function settings(): Settings
    {
        return new Settings($this->site->directory . '/config.ini', '', ['old' => 'new'], new Log($this->site->root . '/log.txt'));
    }
}
