<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests\Platform;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use Umpty\TemplatePhpApp\Platform\Front;
use Umpty\TemplatePhpApp\Platform\Html;
use Umpty\TemplatePhpApp\Platform\Request;
use Umpty\TemplatePhpApp\Platform\Response;
use Umpty\TemplatePhpApp\Platform\Runtime;
use Umpty\TemplatePhpApp\Tests\SiteTestCase;
use Umpty\TemplatePhpApp\Version;
use Umpty\TemplatePhpApp\Web;

#[CoversNamespace('Umpty\TemplatePhpApp')]
final class FrontTest extends SiteTestCase
{
    /**
     * @param array<non-decimal-int-string, string> $server
     */
    #[DataProvider('origins')]
    public function testRefusesAChangeThatAnotherSiteSent(array $server, bool $accepted): void
    {
        self::assertSame($accepted ? 303 : 403, $this->site->request('POST', '/', ['text' => 'x'], server: $server)->status);
    }

    /**
     * @return array<non-decimal-int-string, array{array<non-decimal-int-string, string>, bool}>
     */
    public static function origins(): array
    {
        return [
            'this site' => [['HTTP_SEC_FETCH_SITE' => 'same-origin'], true],
            'another site' => [['HTTP_SEC_FETCH_SITE' => 'cross-site'], false],
            'a neighbour' => [['HTTP_SEC_FETCH_SITE' => 'same-site'], false],
            'no page' => [['HTTP_SEC_FETCH_SITE' => 'none'], false],
            'two answers' => [['HTTP_SEC_FETCH_SITE' => 'cross-site', 'HTTP_ORIGIN' => 'https://app.test'], false],
            'origin of this site' => [['HTTP_ORIGIN' => 'https://app.test'], true],
            'origin of another site' => [['HTTP_ORIGIN' => 'https://evil.test'], false],
            'origin without encryption' => [['HTTP_ORIGIN' => 'http://app.test'], false],
            'opaque origin' => [['HTTP_ORIGIN' => 'null'], false],
            'host that is none' => [['HTTP_ORIGIN' => 'https://a"b', 'HTTP_HOST' => 'a"b'], false],
            'nothing' => [[], false],
        ];
    }

    /**
     * @param array<non-decimal-int-string, string> $server
     */
    #[DataProvider('proxies')]
    public function testBelievesOnlyTheNamedProxyThatItRanOverHttps(string $setting, array $server, bool $believed): void
    {
        file_put_contents($this->site->directory . '/config.ini', "proxy = \"{$setting}\"\n");
        $server = ['HTTPS' => '', 'HTTP_X_FORWARDED_PROTO' => 'https', ...$server];

        self::assertSame($believed, isset($this->site->request('GET', '/', server: $server)->headers['Strict-Transport-Security']));
        self::assertSame($believed ? 303 : 403, $this->site->request('POST', '/', ['text' => 'x'], server: [...$server, 'HTTP_ORIGIN' => 'https://app.test'])->status);
        self::assertSame($believed ? 403 : 303, $this->site->request('POST', '/', ['text' => 'x'], server: [...$server, 'HTTP_ORIGIN' => 'http://app.test'])->status);
    }

    /**
     * @return array<non-decimal-int-string, array{string, array<non-decimal-int-string, string>, bool}>
     */
    public static function proxies(): array
    {
        return [
            'the named proxy' => ['127.0.0.1', ['REMOTE_ADDR' => '127.0.0.1'], true],
            'one of two' => ['10.0.0.1, ::1', ['REMOTE_ADDR' => '::1'], true],
            'a forged header from elsewhere' => ['127.0.0.1', ['REMOTE_ADDR' => '203.0.113.7'], false],
            'no setting' => ['', ['REMOTE_ADDR' => '127.0.0.1'], false],
            'no address of the sender' => ['127.0.0.1', [], false],
            'a proxy that ran without' => ['127.0.0.1', ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_PROTO' => 'http'], false],
        ];
    }

    public function testSendsAFileOfPublicItself(): void
    {
        mkdir($this->site->root . '/public');
        file_put_contents($this->site->root . '/public/app.css', 'p {}');
        file_put_contents($this->site->root . '/public/index.php', '<?php');
        file_put_contents($this->site->root . '/public/.htaccess', '');

        $file = $this->site->request('GET', '/app.css?v=1');
        self::assertSame([200, 'p {}', 'text/css; charset=utf-8', 'public, max-age=31536000, immutable'], [$file->status, $file->body, $file->headers['Content-Type'] ?? null, $file->headers['Cache-Control'] ?? null]);
        self::assertArrayNotHasKey('Cache-Control', $this->site->request('HEAD', '/app.css')->headers);
        foreach (['/index.php', '/.htaccess', '/app.css/', '/x/../app.css', '/none.css'] as $address) {
            self::assertSame(404, $this->site->request('GET', $address)->status, $address);
        }
        self::assertSame(404, $this->site->request('POST', '/app.css')->status);
    }

    public function testSaysThatTheDiskIsFull(): void
    {
        $server = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/'];
        $front = new Front($this->site->root, Web::installation($this->site->directory, Version::CURRENT));

        $page = $front->respond($server, Request::fromPhp($server, [], []), static function (Runtime $runtime): Response {
            $runtime->database->change('PRAGMA max_page_count = 1');
            $runtime->database->change('INSERT INTO notes (text, created_at) VALUES (:text, 0)', ['text' => str_repeat('x', 100000)]);

            return Response::redirect('/');
        });

        self::assertShows('the disk of this site is full', $page, 500);
        self::assertStringContainsString('database or disk is full', (string) file_get_contents($this->site->directory . '/log.txt'));
    }

    public function testSendsSecurityHeaders(): void
    {
        $headers = $this->site->request('GET', '/')->headers;

        self::assertSame(['no-store', 'nosniff', 'max-age=63072000'], [$headers['Cache-Control'] ?? null, $headers['X-Content-Type-Options'] ?? null, $headers['Strict-Transport-Security'] ?? null]);
        self::assertStringContainsString("default-src 'none'", $headers['Content-Security-Policy'] ?? '');
        self::assertArrayNotHasKey('Strict-Transport-Security', $this->site->request('GET', '/', server: ['HTTPS' => ''])->headers);
    }

    public function testDoesNotServeFromAWebRootThatHoldsTheData(): void
    {
        $root = $this->site->root;

        self::assertShows('Point it at the directory public', $this->site->request('GET', '/', server: ['DOCUMENT_ROOT' => $root]), 503);
        self::assertSame(503, $this->site->request('GET', '/', server: ['DOCUMENT_ROOT' => dirname($root), 'HTTP_UMPTY_GUARD' => '1'])->status);
        self::assertFileDoesNotExist($this->site->directory . '/data.sqlite');
        self::assertSame(200, $this->site->request('GET', '/', server: ['DOCUMENT_ROOT' => $root, 'REDIRECT_UMPTY_GUARD' => '1'])->status);
        self::assertSame(200, $this->site->request('GET', '/', server: ['DOCUMENT_ROOT' => $this->site->directory])->status);
        $inPublic = ['DOCUMENT_ROOT' => $root, 'SCRIPT_NAME' => '/x/public/index.php'];
        self::assertShows('Point it at the directory public', $this->site->request('GET', '/x/public/', server: $inPublic), 503);
        $answer = $this->site->request('GET', '/x/public/', server: [...$inPublic, 'REDIRECT_UMPTY_PUBLIC' => '1']);
        self::assertSame([303, '/x/'], [$answer->status, $answer->headers['Location'] ?? null]);
    }

    public function testReportsAFailureWithoutDetails(): void
    {
        $this->site->request('GET', '/');
        $this->site->database()->change('DROP TABLE notes');

        $page = $this->site->request('GET', '/');

        self::assertShows('Something went wrong', $page, 500);
        self::assertStringNotContainsString('notes', $page->body);
        self::assertStringContainsString('no such table: notes', (string) file_get_contents($this->site->directory . '/log.txt'));
    }

    public function testTheLinterRefusesAQueryBuiltFromInput(): void
    {
        $this->site->request('POST', '/', ['text' => 'a']);
        $this->site->request('POST', '/', ['text' => 'b']);
        $id = Request::fromPhp([], ['id' => '1 OR 1 = 1'], [])->query['id'] ?? '';

        // @phpstan-ignore argument.type (the proof: when the linter stops refusing this query, it reports this line)
        self::assertSame(2, $this->site->database()->change("DELETE FROM notes WHERE id = {$id}"));
    }

    public function testCallsAFailureAnUpdateWhileFilesAreBeingReplaced(): void
    {
        $this->site->request('GET', '/');
        $this->site->database()->change('DROP TABLE notes');
        mkdir($this->site->root . '/src');
        touch($this->site->root . '/src/App.php');

        self::assertShows('An update is being put in place.', $this->site->request('GET', '/'), 503);
        self::assertStringContainsString('warning While files were being replaced: PDOException', (string) file_get_contents($this->site->directory . '/log.txt'));
    }

    public function testNoticesAFormThatPhpThrewAway(): void
    {
        self::assertShows('Too large', $this->site->request('POST', '/', server: ['CONTENT_LENGTH' => '99999999', 'HTTP_SEC_FETCH_SITE' => 'same-origin']), 413);
    }

    public function testKeepsARequestThatHasNoFormAndFits(): void
    {
        $request = Request::fromPhp(['REQUEST_METHOD' => 'POST', 'CONTENT_LENGTH' => '20', 'HTTP_X_FORWARDED_PROTO' => 'https'], [], []);

        self::assertFalse($request->truncated);
        self::assertFalse($request->secure);
    }

    #[DataProvider('addresses')]
    public function testFindsItsPlaceInTheAddress(string $uri, string $script, string $base, string $path): void
    {
        $request = Request::fromPhp(['REQUEST_URI' => $uri, 'SCRIPT_NAME' => $script], ['a' => ['b'], 'c' => 'd'], []);

        self::assertSame([$base, $path, ['c' => 'd']], [$request->base, $request->path, $request->query]);
    }

    /**
     * @return array<non-decimal-int-string, array{string, string, string, string}>
     */
    public static function addresses(): array
    {
        return [
            'own host' => ['/a/b?c=d', '/index.php', '', '/a/b'],
            'directory' => ['/app/a', '/app/index.php', '/app', '/a'],
            'directory through the root' => ['/app/', '/app/public/index.php', '/app', '/'],
            'public in the address' => ['/app/public/a', '/app/public/index.php', '/app/public', '/a'],
            'two slashes' => ['//evil.test/x', '/index.php', '', '/evil.test/x'],
            'elsewhere' => ['/b', '/app/index.php', '', '/b'],
        ];
    }

    /**
     * @param array<non-decimal-int-string, bool|int|string|null> $attributes
     */
    #[DataProvider('unsafeMarkup')]
    public function testRefusesUnsafeMarkup(string $tag, array $attributes, string $content): void
    {
        $this->expectException(InvalidArgumentException::class);

        Html::tag($tag, $attributes, ...($content === '' ? [] : [$content]));
    }

    /**
     * @return array<non-decimal-int-string, array{string, array<non-decimal-int-string, bool|int|string|null>, string}>
     */
    public static function unsafeMarkup(): array
    {
        return [
            'script address' => ['a', ['href' => 'javascript:alert(1)'], ''],
            'other host' => ['a', ['href' => '//evil.test'], ''],
            'other host with a backslash' => ['a', ['href' => '/\evil.test'], ''],
            'event' => ['a', ['onclick' => 'alert(1)'], ''],
            'style' => ['p', ['style' => 'x'], ''],
            'script content' => ['script', [], 'alert(1)'],
            'style element' => ['style', [], 'x'],
            'tag' => ['a b', [], ''],
            'attribute' => ['a', ['x y' => '1'], ''],
        ];
    }

    public function testWritesAttributesAndText(): void
    {
        $html = Html::tag('input', ['value' => '"<&\'', 'required' => true, 'checked' => false, 'id' => null, 'size' => 3]);

        self::assertSame("<!doctype html>\n<p><input value=\"&quot;&lt;&amp;&apos;\" required size=\"3\">a &lt; b\u{fffd}</p>\n", Html::tag('p', [], $html, "a < b\xff")->document());
    }
}
