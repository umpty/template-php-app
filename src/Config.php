<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp;

/**
 * The settings of an installation. A value that is missing or out of range is its default.
 */
final readonly class Config
{
    public const string DEFAULTS = <<<'INI'
        ; An update keeps this file.

        ; The name at the top of the page.
        title = "template-php-app"

        ; The address of a proxy in front of this site that ends HTTPS, as PHP sees it.
        ; Only from there X-Forwarded-Proto is believed. More than one: with spaces between.
        proxy = ""

        INI;

    /** The old name of a setting and its current one. */
    public const array RENAMED = ['name' => 'title'];

    private const int LONGEST_TITLE = 60;

    private function __construct(public string $title) {}

    /**
     * @param array<array-key, mixed> $settings
     */
    public static function from(array $settings): self
    {
        $title = $settings['title'] ?? null;

        return new self(is_string($title) && trim($title) !== '' ? mb_substr(mb_scrub(trim($title)), 0, self::LONGEST_TITLE) : 'template-php-app');
    }
}
