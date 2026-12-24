<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

use ErrorException;

/**
 * Reads `config.ini`, creates it on the first start, gives a renamed setting its new name and adds a new one.
 */
final readonly class Settings
{
    /**
     * @param string                $defaults the file of a new installation
     * @param array<string, string> $renamed  the old name of a setting and its current one
     */
    public function __construct(private string $path, private string $defaults, private array $renamed, private Log $log) {}

    /**
     * @return array<array-key, mixed>
     *
     * @throws Unavailable when the file cannot be read or is not valid
     */
    public function read(): array
    {
        if (!is_file($this->path)) {
            $this->write($this->defaults);
        }
        $content = is_readable($this->path) ? file_get_contents($this->path) : false;
        if ($content === false) {
            throw new Unavailable('The settings in config.ini cannot be read. Check the permissions of the file.');
        }
        $current = $this->complete($this->rename($content));
        if ($current !== $content) {
            $this->store($current);
        }

        $values = self::parse($current);
        foreach (array_keys(array_diff_key($values, self::parse($this->defaults))) as $name) {
            $this->log->warningOnce("config.ini has a setting that does not exist: {$name}");
        }

        return $values;
    }

    /**
     * Changes only the names. A setting that is there under both keeps its current one.
     */
    private function rename(string $content): string
    {
        foreach ($this->renamed as $old => $new) {
            if (preg_match("/^[ \\t]*{$new}[ \\t]*=/m", $content) !== 1) {
                $content = preg_replace("/^([ \\t]*){$old}(?=[ \\t]*=)/m", "\\1{$new}", $content) ?? $content;
            }
        }

        return $content;
    }

    /**
     * Puts a setting that a newer version brought at the end, with the remark above it. One that the owner has in a remark is there.
     */
    private function complete(string $content): string
    {
        $blocks = preg_split('/\n\s*\n/', $this->defaults);
        foreach ($blocks === false ? [] : $blocks as $block) {
            if (preg_match('/^[ \t]*([\w.-]+)[ \t]*=/m', $block, $name) === 1 && preg_match("/^[ \\t;#]*{$name[1]}[ \\t]*=/m", $content) !== 1) {
                $content .= (in_array(substr($content, -1), ['', "\n"], true) ? '' : "\n") . "\n" . trim($block) . "\n";
            }
        }

        return $content;
    }

    /**
     * When the file cannot be written the settings still work: under their old name, and a new one with its default.
     */
    private function store(string $content): void
    {
        try {
            $this->write($content);
        } catch (ErrorException|Unavailable $error) {
            $this->log->warning("config.ini is not as this version writes it and cannot be changed: {$error->getMessage()}");
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function parse(string $content): array
    {
        try {
            $values = parse_ini_string($content, false, INI_SCANNER_RAW);
        } catch (ErrorException) {
            $values = false;
        }
        if ($values === false) {
            throw new Unavailable('The settings in config.ini cannot be read. Look for a line without a value or a quote that is not closed.');
        }

        return $values;
    }

    /**
     * @throws ErrorException when the file cannot be created or put in place
     * @throws Unavailable    when there is no space
     */
    private function write(string $content): void
    {
        $new = $this->path . '.' . bin2hex(random_bytes(4));
        try {
            $complete = file_put_contents($new, $content) === strlen($content);
        } catch (ErrorException $error) {
            if (!is_file($new)) {
                throw $error;
            }
            $complete = false;
        }
        if (!$complete) {
            unlink($new);

            throw new Unavailable('The settings in config.ini cannot be written. Check the free space.');
        }
        chmod($new, 0o600);
        rename($new, $this->path);
    }
}
