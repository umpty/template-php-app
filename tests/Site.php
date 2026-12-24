<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Umpty\TemplatePhpApp\Platform\Database;
use Umpty\TemplatePhpApp\Platform\Front;
use Umpty\TemplatePhpApp\Platform\Request;
use Umpty\TemplatePhpApp\Platform\Response;
use Umpty\TemplatePhpApp\Version;
use Umpty\TemplatePhpApp\Web;

/**
 * An installation in a temporary directory.
 */
final readonly class Site
{
    public const int NOW = 1800000000;

    public string $root;
    public string $directory;

    public function __construct()
    {
        $this->root = sys_get_temp_dir() . '/template-php-app-' . bin2hex(random_bytes(8));
        $this->directory = $this->root . '/var';
        mkdir($this->directory, 0o700, true);
    }

    /**
     * @param array<non-decimal-int-string, string> $form
     * @param array<non-decimal-int-string, string> $server
     */
    public function request(string $method, string $address, array $form = [], int $now = self::NOW, array $server = ['HTTP_SEC_FETCH_SITE' => 'same-origin']): Response
    {
        $server = [...['REQUEST_METHOD' => $method, 'REQUEST_URI' => $address, 'SCRIPT_NAME' => '/index.php', 'HTTPS' => 'on', 'HTTP_HOST' => 'app.test', 'REQUEST_TIME' => $now], ...$server];

        parse_str(explode('?', $address, 2)[1] ?? '', $query);

        return new Front($this->root, Web::installation($this->directory, Version::CURRENT))->respond($server, Request::fromPhp($server, $query, $form), Web::program(...));
    }

    public function database(): Database
    {
        return Web::installation($this->directory, Version::CURRENT)->open()->database;
    }

    public static function copy(string $from, string $to): void
    {
        mkdir($to, recursive: true);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($files as $file) {
            if ($file instanceof SplFileInfo) {
                $target = $to . substr($file->getPathname(), strlen($from));
                $file->isDir() ? mkdir($target) : copy($file->getPathname(), $target);
            }
        }
    }

    public function remove(): void
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            if ($file instanceof SplFileInfo) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
        }
        rmdir($this->root);
    }
}
