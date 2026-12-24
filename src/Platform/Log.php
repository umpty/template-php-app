<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

use ErrorException;

/**
 * Problems for the person who runs the installation.
 */
final readonly class Log
{
    private const int LARGEST = 1048576;

    public function __construct(private string $path) {}

    public function warning(string $message): void
    {
        $this->write('warning', $message);
    }

    /**
     * For what every request would find again.
     */
    public function warningOnce(string $message): void
    {
        if (!is_readable($this->path) || !str_contains((string) file_get_contents($this->path), " {$message}\n")) {
            $this->warning($message);
        }
    }

    public function error(string $message): void
    {
        $this->write('error', $message);
    }

    private function write(string $level, string $message): void
    {
        $line = gmdate('Y-m-d\TH:i:s\Z') . " {$level} " . preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message) . "\n";
        try {
            $written = $this->append($line);
        } catch (ErrorException) {
            $written = false;
        }
        if (!$written) {
            error_log(rtrim($line));
        }
    }

    /**
     * @throws ErrorException when the disk is full
     */
    private function append(string $line): bool
    {
        if (is_file($this->path) && filesize($this->path) > self::LARGEST) {
            rename($this->path, $this->path . '.old');
        }
        $existed = is_file($this->path);
        if (!is_writable($existed ? $this->path : dirname($this->path))) {
            return false;
        }
        if (!$existed) {
            touch($this->path);
            chmod($this->path, 0o600);
        }

        return file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX) === strlen($line);
    }
}
