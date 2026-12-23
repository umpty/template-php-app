<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

use Closure;
use ErrorException;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Opens the data of an installation, and brings it to the format of this version when it is older.
 */
final readonly class Installation
{
    private const int WAIT_FOR_UPDATE_SECONDS = 2;
    private const int WAIT_FOR_REQUESTS_SECONDS = 10;
    private const int KEPT_BACKUPS = 3;

    public Paths $paths;
    public Log $log;
    private int $format;

    /**
     * @param string                                   $directory where everything of the user is
     * @param string                                   $defaults  the `config.ini` of a new installation
     * @param array<string, string>                    $renamed   the old name of a setting and its current one
     * @param non-empty-array<int, Closure(PDO): void> $steps     from each format of the database to the next, under the number they lead to
     */
    public function __construct(string $directory, private string $version, private string $defaults, private array $renamed, private array $steps)
    {
        $this->paths = new Paths($directory);
        $this->log = new Log($this->paths->log);
        $this->format = array_key_last($steps);
    }

    /**
     * @throws Unavailable when the data cannot be used now or not by this version
     */
    public function open(): Runtime
    {
        $this->prepare();
        $lock = $this->lock();
        if (!self::wait($lock, LOCK_SH, self::WAIT_FOR_UPDATE_SECONDS)) {
            throw new Unavailable('An update is being finished.', passes: true);
        }
        $settings = new Settings($this->paths->settings, $this->defaults, $this->renamed, $this->log)->read();
        try {
            $database = $this->database();
            $found = self::format($database);
        } catch (PDOException $error) {
            $this->log->error("data.sqlite cannot be opened: {$error->getMessage()}");

            throw new Unavailable('The data cannot be opened. The reason is in log.txt.');
        }
        if ($found > $this->format) {
            throw $this->newer($database);
        }
        if ($found < $this->format) {
            $this->update($database, $lock);
        }

        return new Runtime($this->version, $settings, $database, $this->paths, $this->log, $lock);
    }

    private function prepare(): void
    {
        foreach ([$this->paths->directory, $this->paths->backups] as $directory) {
            if (is_dir($directory)) {
                continue;
            }
            if (!is_writable(dirname($directory)) || (!mkdir($directory, 0o700) && !is_dir($directory))) {
                throw new Unavailable('The directory var cannot be created. Create it and let PHP write to it.');
            }
        }
        if (!is_writable($this->paths->directory)) {
            throw new Unavailable('PHP cannot write to the directory var. Change its owner or its permissions.');
        }
    }

    /**
     * @return resource
     */
    private function lock(): mixed
    {
        $lock = is_file($this->paths->lock) && !is_writable($this->paths->lock) ? false : fopen($this->paths->lock, 'c');
        if ($lock === false) {
            throw new Unavailable('PHP cannot write to the files in the directory var. Change their owner or their permissions.');
        }

        return $lock;
    }

    /**
     * @param resource        $lock
     * @param LOCK_EX|LOCK_SH $kind
     */
    private static function wait(mixed $lock, int $kind, int $seconds): bool
    {
        $until = hrtime(true) + $seconds * 1_000_000_000;
        while (!flock($lock, $kind | LOCK_NB)) {
            if (hrtime(true) > $until) {
                return false;
            }
            usleep(20_000);
        }

        return true;
    }

    private function database(): Database
    {
        $existed = is_file($this->paths->database);
        $database = Database::open($this->paths->database);
        if (!$existed) {
            chmod($this->paths->database, 0o600);
        }

        return $database;
    }

    private static function format(Database $database): int
    {
        return $database->row('PRAGMA user_version')?->number('user_version') ?? 0;
    }

    private function newer(Database $database): Unavailable
    {
        try {
            $release = $database->row("SELECT value FROM facts WHERE name = 'version'")?->text('value');
        } catch (PDOException) {
            $release = null;
        }
        $needed = $release === null ? 'a newer version' : "version {$release} or newer";

        return new Unavailable("The data was written by a newer version and was not touched. It needs {$needed}, and this is {$this->version}.");
    }

    /**
     * @param resource $lock
     */
    private function update(Database $database, mixed $lock): void
    {
        flock($lock, LOCK_UN);
        if (!self::wait($lock, LOCK_EX, self::WAIT_FOR_REQUESTS_SECONDS)) {
            throw new Unavailable('An update is being finished.', passes: true);
        }
        set_time_limit(0);
        ignore_user_abort(true);
        $found = self::format($database);
        if ($found < $this->format) {
            $backup = null;
            try {
                $backup = $found === 0 ? null : $this->backUp($database, $found);
                $this->migrate($database, $found);
            } catch (ErrorException|PDOException|RuntimeException $error) {
                $this->log->error("The update to format {$this->format} failed: {$error->getMessage()}. "
                    . ($backup === null ? 'Nothing was changed.' : "The data as it was is in {$backup}."));

                throw new Unavailable('The update could not be finished. No data was lost. The reason is in log.txt.');
            }
        }
        flock($lock, LOCK_SH);
    }

    /**
     * A step and its number are one transaction, so an update that was interrupted goes on where it stopped.
     *
     * @throws PDOException     when a step fails
     * @throws RuntimeException when a value cannot be converted
     */
    private function migrate(Database $database, int $found): void
    {
        foreach ($this->steps as $format => $step) {
            if ($format <= $found) {
                continue;
            }
            $database->transaction(function () use ($database, $format, $step): void {
                $database->change('CREATE TABLE IF NOT EXISTS facts (name TEXT PRIMARY KEY, value TEXT NOT NULL) WITHOUT ROWID');
                $step($database->connection);
                $database->change(
                    "INSERT INTO facts (name, value) VALUES ('version', :version) ON CONFLICT (name) DO UPDATE SET value = excluded.value",
                    ['version' => $this->version],
                );
                $database->change("PRAGMA user_version = {$format}");
            });
        }
    }

    /**
     * @throws ErrorException when the copy cannot be put in place
     * @throws PDOException   when it cannot be written
     */
    private function backUp(Database $database, int $found): string
    {
        $path = $this->paths->backups . "/format-{$found}.sqlite";
        $new = $path . '.new';
        if (is_file($new)) {
            unlink($new);
        }
        try {
            $database->change('VACUUM INTO :path', ['path' => $new]);
        } catch (PDOException $error) {
            if (is_file($new)) {
                unlink($new);
            }

            throw $error;
        }
        chmod($new, 0o600);
        rename($new, $path);
        $this->dropOldBackups();

        return $path;
    }

    private function dropOldBackups(): void
    {
        $backups = glob($this->paths->backups . '/format-*.sqlite');
        if ($backups === false) {
            return;
        }
        natsort($backups);
        foreach (array_slice(array_values($backups), 0, -self::KEPT_BACKUPS) as $path) {
            unlink($path);
        }
    }
}
