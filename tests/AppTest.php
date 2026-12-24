<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests;

use PHPUnit\Framework\Attributes\CoversNamespace;
use Umpty\TemplatePhpApp\Web;

#[CoversNamespace('Umpty\TemplatePhpApp')]
final class AppTest extends SiteTestCase
{
    public function testKeepsANoteAndShowsItAsText(): void
    {
        self::assertShows('Notes appear here', $this->site->request('GET', '/'));

        $answer = $this->site->request('POST', '/', ['text' => ' <script>alert(1)</script> ']);

        self::assertSame([303, '/'], [$answer->status, $answer->headers['Location'] ?? null]);
        $page = $this->site->request('GET', '/');
        self::assertShows('<script>alert(1)</script>', $page);
        self::assertStringNotContainsString('<script>', $page->body);
        self::assertStringContainsString('2027-01-15 08:00', $page->body);
    }

    public function testShowsAgainWhatCannotBeKept(): void
    {
        self::assertShows('Write something first.', $this->site->request('POST', '/', ['text' => " \n"]), 422);
        self::assertShows('Write something first.', $this->site->request('POST', '/'), 422);
        $long = $this->site->request('POST', '/', ['text' => str_repeat('"', 501)]);
        self::assertShows('Use at most 500 characters.', $long, 422);
        self::assertShows(str_repeat('"', 501), $long, 422);
        self::assertShows('Notes appear here', $this->site->request('GET', '/'));
    }

    public function testKnowsOneAddress(): void
    {
        self::assertShows('Not found', $this->site->request('GET', '/var/data.sqlite'), 404);
        self::assertShows('Not found', $this->site->request('PUT', '/'), 404);
    }

    public function testNamesTheExtensionsThatComposerRequires(): void
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__) . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertIsArray($manifest['require'] ?? null);
        $required = array_values(array_filter(array_keys($manifest['require']), static fn(int|string $name): bool => str_starts_with((string) $name, 'ext-')));

        self::assertSame($required, array_map(static fn(string $extension): string => 'ext-' . strtolower(strtr($extension, ' ', '-')), Web::EXTENSIONS));
        foreach (Web::EXTENSIONS as $extension) {
            self::assertStringContainsString("`{$extension}`", (string) file_get_contents(dirname(__DIR__) . '/README.md'));
        }
    }

    public function testUsesItsNameWhenTheSettingIsEmpty(): void
    {
        file_put_contents($this->site->directory . '/config.ini', "title =\n");

        self::assertShows('template-php-app', $this->site->request('GET', '/'));
    }
}
