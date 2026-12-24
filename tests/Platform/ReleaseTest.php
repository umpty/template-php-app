<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests\Platform;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\UsesNamespace;
use RuntimeException;
use Umpty\TemplatePhpApp\Platform\Release;
use Umpty\TemplatePhpApp\Tests\Site;
use Umpty\TemplatePhpApp\Tests\SiteTestCase;
use Umpty\TemplatePhpApp\Version;

/**
 * An update under a server that has the previous version in its cache, with the settings such servers have.
 */
#[CoversClass(Release::class)]
#[UsesNamespace('Umpty\TemplatePhpApp')]
final class ReleaseTest extends SiteTestCase
{
    private const string NEXT = '99.0.0';

    private string $address = '';

    /** @var list<resource> */
    private array $servers = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['src', 'public'] as $part) {
            Site::copy(dirname(__DIR__, 2) . "/{$part}", "{$this->site->root}/{$part}");
        }
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server);
            proc_close($server);
        }
        parent::tearDown();
    }

    /**
     * @param list<string> $settings
     */
    #[TestWith([['opcache.validate_timestamps=1', 'opcache.revalidate_freq=60']], 'files are checked now and then')]
    #[TestWith([['opcache.validate_timestamps=0']], 'files are never checked')]
    #[TestWith([['opcache.validate_timestamps=0', 'opcache.restrict_api=/nowhere']], 'and the cache is closed to programs')]
    public function testRunsTheNewVersionFromTheFirstRequestOn(array $settings): void
    {
        $this->serve($settings);
        self::assertStringContainsString('OK ' . Version::CURRENT, $this->ask('/'));
        self::assertStringContainsString('OK ' . Version::CURRENT, $this->ask('/'));

        $this->update();

        for ($request = 0; $request < 10; ++$request) {
            self::assertStringContainsString('OK ' . self::NEXT, $this->ask('/'));
        }
        self::assertSame([], glob($this->site->directory . '/log.txt'));
    }

    /**
     * @param list<string> $settings
     */
    #[TestWith([['opcache.validate_timestamps=1', 'opcache.revalidate_freq=60'], true], 'files are checked now and then')]
    #[TestWith([['opcache.validate_timestamps=0'], true], 'files are never checked')]
    #[TestWith([['opcache.validate_timestamps=0', 'opcache.restrict_api=/nowhere'], false], 'and the cache is closed to programs')]
    public function testEmptiesTheCacheOnceTheFilesHaveSettled(array $settings, bool $allowed): void
    {
        file_put_contents("{$this->site->root}/public/later.php", <<<'PHP'
            <?php
            require_once dirname(__DIR__) . '/src/Platform/Autoloader.php';
            Umpty\TemplatePhpApp\Platform\Autoloader::register();
            $cached = Umpty\TemplatePhpApp\Version::CURRENT;
            $version = Umpty\TemplatePhpApp\Platform\Release::prepare(dirname(__DIR__), $cached, time() + 3600);
            echo "{$cached} {$version} ", ini_get('opcache.enable');
            PHP);
        $this->serve($settings);
        self::assertSame(Version::CURRENT . ' ' . Version::CURRENT . ' 1', $this->ask('/later.php'));

        $this->update();

        self::assertSame(Version::CURRENT . ' ' . self::NEXT . ($allowed ? ' 1' : ' 0'), $this->ask('/later.php'));
        self::assertSame(($allowed ? self::NEXT : Version::CURRENT) . ' ' . self::NEXT . ($allowed ? ' 1' : ' 0'), $this->ask('/later.php'));
    }

    public function testAnswersWithAPageWhileFilesAreMissing(): void
    {
        $this->serve([]);
        $this->ask('/');

        unlink("{$this->site->root}/src/App.php");
        self::assertMatchesRegularExpression('/^503 .*An update is being put in place\./s', $this->ask('/'));

        unlink("{$this->site->root}/src/Version.php");
        self::assertMatchesRegularExpression('/^503 .*An update is being put in place, or a file/s', $this->ask('/'));
        self::assertContains('Refresh: 2', http_get_last_response_headers() ?? []);
        self::assertMatchesRegularExpression('/^503 /', $this->ask('/', 'POST'));
        self::assertNotContains('Refresh: 2', http_get_last_response_headers() ?? []);
    }

    public function testDoesWithoutTheCacheUntilTheFilesHaveSettled(): void
    {
        self::assertSame(Version::CURRENT, Release::prepare($this->site->root, Version::CURRENT, time() + 40));
        self::assertNotSame('0', ini_get('opcache.enable'));
        self::assertSame(Version::CURRENT, Release::prepare($this->site->root, Version::CURRENT, time() + 20));
        self::assertSame('0', ini_get('opcache.enable'));
        self::assertSame(Version::CURRENT, Release::prepare($this->site->root, '0.0.1', time() + 3600));
        self::assertTrue(Release::isChanging($this->site->root, time()));
        self::assertFalse(Release::isChanging($this->site->root, time() + 40));
    }

    public function testDoesNotGuessTheVersion(): void
    {
        file_put_contents("{$this->site->root}/src/Version.php", '<?php');

        $this->expectException(RuntimeException::class);

        Release::prepare($this->site->root, Version::CURRENT, time());
    }

    /**
     * Puts a next version in place that has another class where this one has `NotesPage`.
     */
    private function update(): void
    {
        $source = $this->site->root . '/src';
        foreach (['App', 'NotesPage', 'Version'] as $class) {
            $content = str_replace(['NotesPage', "'" . Version::CURRENT . "'"], ['NextPage', "'" . self::NEXT . "'"], (string) file_get_contents("{$source}/{$class}.php"));
            unlink("{$source}/{$class}.php");
            file_put_contents("{$source}/" . ($class === 'NotesPage' ? 'NextPage' : $class) . '.php', $content);
        }
    }

    /**
     * @param list<string> $settings
     */
    private function serve(array $settings): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $this->address = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $command = [PHP_BINARY];
        foreach (['opcache.enable=1', 'opcache.file_update_protection=0', ...$settings] as $setting) {
            array_push($command, '-d', $setting);
        }
        $log = "{$this->site->root}/server.log";
        $server = proc_open([...$command, '-S', $this->address, '-t', "{$this->site->root}/public"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', $log, 'w']], $pipes);
        self::assertIsResource($server);
        $this->servers[] = $server;
        $until = microtime(true) + 10;
        while (!str_contains((string) file_get_contents($log), 'started')) {
            self::assertLessThan($until, microtime(true), 'The server did not start');
            usleep(10_000);
        }
    }

    /**
     * The body of an answer. For a page of the program it starts with the status and the version in the footer.
     */
    private function ask(string $address, string $method = 'GET'): string
    {
        $body = (string) file_get_contents("http://{$this->address}{$address}", context: stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'timeout' => 20]]));
        if (preg_match('~<footer class="muted">([^<]+)</footer>~', $body, $match) === 1) {
            return "OK {$match[1]}";
        }
        preg_match('~^HTTP/\S+ (\d+)~', http_get_last_response_headers()[0] ?? '', $status);
        $status = $status[1] ?? '';

        return $status === '200' ? $body : "{$status} {$body}";
    }
}
