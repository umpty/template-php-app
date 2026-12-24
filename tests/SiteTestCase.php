<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests;

use Override;
use PHPUnit\Framework\TestCase;
use Umpty\TemplatePhpApp\Platform\Front;
use Umpty\TemplatePhpApp\Platform\Response;
use Umpty\TemplatePhpApp\Version;

abstract class SiteTestCase extends TestCase
{
    protected Site $site;

    #[Override]
    protected function setUp(): void
    {
        Front::failOnWarnings();
        $this->site = new Site();
    }

    #[Override]
    protected function tearDown(): void
    {
        restore_error_handler();
        $this->site->remove();
    }

    final protected static function assertShows(string $text, Response $response, int $status = 200): void
    {
        self::assertSame($status, $response->status, $response->body);
        self::assertStringContainsString(htmlspecialchars($text, ENT_QUOTES | ENT_HTML5), $response->body);
        preg_match_all('~ (?:href|src)="([^"?#]*)([^"]*)"~', $response->body, $links, PREG_SET_ORDER);
        foreach ($links as [, $path, $rest]) {
            if (is_file(dirname(__DIR__) . '/public' . $path)) {
                self::assertSame('?v=' . rawurlencode(Version::CURRENT), $rest, "The page links {$path}, a file of public. Its address needs the version: a browser keeps what has one for a year, and asks again for what has another.");
            }
        }
    }
}
