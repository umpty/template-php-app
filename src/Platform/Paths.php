<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

/**
 * Where everything of the user is. All of it is in one directory that Git ignores and no archive contains.
 */
final readonly class Paths
{
    public string $settings;
    public string $database;
    public string $backups;
    public string $lock;
    public string $entrance;
    public string $log;

    public function __construct(public string $directory)
    {
        $this->settings = $directory . '/config.ini';
        $this->database = $directory . '/data.sqlite';
        $this->backups = $directory . '/backups';
        $this->lock = $directory . '/lock';
        $this->entrance = $directory . '/lock-entrance';
        $this->log = $directory . '/log.txt';
    }
}
