<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Keeps a server that caches compiled code from mixing two versions of the program after an update.
 *
 * OPcache looks at a file again after `opcache.revalidate_freq` seconds, for each file at another moment, or never. Until
 * then a cached class of the previous version asks for one that the update has removed. So a request that comes shortly
 * after an update, or that finds another version in the cache than on the disk, does without the cache: slower, and right.
 * This works for every setting and needs no permission. Once the files have settled the cache is emptied, where that is
 * allowed.
 *
 * The entry point loads this class before it knows about an update, so the previous version of it may be the one that
 * runs. `prepare` keeps its parameters, and nothing after it uses this class except `isChanging`.
 */
final class Release
{
    private const int SETTLED_SECONDS = 30;

    /**
     * Returns the version of the program on the disk, and makes sure that the rest of the request runs that one.
     *
     * @param string $root   the directory of the program
     * @param string $cached the version that the server has in its cache
     *
     * @throws RuntimeException when the file with the version is being replaced at this moment
     */
    public static function prepare(string $root, string $cached, int $now): string
    {
        $path = $root . '/src/Version.php';
        $content = is_file($path) ? file_get_contents($path) : false;
        if ($content === false || preg_match("/ CURRENT = '([^']+)'/", $content, $match) !== 1) {
            throw new RuntimeException('src/Version.php cannot be read');
        }
        $age = $now - (int) filectime($path);
        $cacheIsRight = $match[1] === $cached ? $age > (int) ini_get('opcache.revalidate_freq') + 1 : $age > self::SETTLED_SECONDS && self::emptyCache($root);
        if ($cacheIsRight && $age > self::SETTLED_SECONDS) {
            return $match[1];
        }
        if (ini_set('opcache.enable', '0') === false) {
            throw new RuntimeException('The server does not let a request do without OPcache');
        }

        return $match[1];
    }

    /**
     * Whether files of the program were replaced in the last seconds. What goes wrong then is not a fault: a request
     * that was running, or that came between two files, saw half of each version.
     */
    public static function isChanging(string $root, int $now): bool
    {
        foreach (self::files($root) as $file) {
            if ($file->getCTime() >= $now - self::SETTLED_SECONDS) {
                return true;
            }
        }

        return false;
    }

    /**
     * Drops every file of the program from the cache, the version last: until then the next request starts over.
     * Returns false when the server does not allow it or has nothing it can drop from.
     */
    private static function emptyCache(string $root): bool
    {
        $restriction = ini_get('opcache.restrict_api');
        $script = $_SERVER['SCRIPT_FILENAME'] ?? null;
        if (is_string($restriction) && $restriction !== '' && !(is_string($script) && str_starts_with($script, $restriction))) {
            return false;
        }
        foreach (self::files($root) as $file) {
            if ($file->getExtension() === 'php' && $file->getFilename() !== 'Version.php' && !opcache_invalidate($file->getPathname(), true)) {
                return false;
            }
        }

        return opcache_invalidate($root . '/src/Version.php', true);
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private static function files(string $root): iterable
    {
        clearstatcache();
        foreach (array_filter(["{$root}/public", "{$root}/src"], is_dir(...)) as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $file) {
                if ($file instanceof SplFileInfo) {
                    yield $file;
                }
            }
        }
    }
}
