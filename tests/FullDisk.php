<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests;

/**
 * A disk without free space: a path after `full://` is a file that can be created and not written.
 */
final class FullDisk
{
    /** @var resource|null */
    public mixed $context = null;

    public static function at(string $path): string
    {
        if (!in_array('full', stream_get_wrappers(), true)) {
            stream_wrapper_register('full', self::class);
        }

        return 'full://' . $path;
    }

    public function stream_open(string $path): bool
    {
        return touch(self::real($path));
    }

    public function stream_write(): int
    {
        return 0;
    }

    public function stream_lock(): bool
    {
        return true;
    }

    public function stream_metadata(string $path, int $option, mixed $value): bool
    {
        return $option === STREAM_META_ACCESS && is_int($value) ? chmod(self::real($path), $value) : touch(self::real($path));
    }

    /**
     * @return array<array-key, int>|false
     */
    public function url_stat(string $path): array|false
    {
        return file_exists(self::real($path)) ? stat(self::real($path)) : false;
    }

    public function unlink(string $path): bool
    {
        return unlink(self::real($path));
    }

    private static function real(string $path): string
    {
        return substr($path, strlen('full://'));
    }
}
