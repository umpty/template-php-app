<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

/**
 * Finds a class of the program by its name. A clone has no Composer autoloader.
 */
final class Autoloader
{
    private const string PREFIX = 'Umpty\TemplatePhpApp\\';

    public static function register(): void
    {
        spl_autoload_register(static function (string $class): void {
            if (!str_starts_with($class, self::PREFIX)) {
                return;
            }
            $path = dirname(__DIR__) . '/' . strtr(substr($class, strlen(self::PREFIX)), '\\', '/') . '.php';
            if (is_file($path)) {
                require $path;
            }
        });
    }
}
