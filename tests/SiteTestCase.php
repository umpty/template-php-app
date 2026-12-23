<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests;

use Override;
use PHPUnit\Framework\TestCase;
use Umpty\TemplatePhpApp\Platform\Front;
use Umpty\TemplatePhpApp\Platform\Response;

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
    }
}
