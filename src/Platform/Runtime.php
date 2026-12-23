<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

/**
 * An installation that is ready to serve. As long as it exists, no update changes the data: it holds
 * the lock.
 */
final readonly class Runtime
{
    /**
     * @param array<array-key, mixed> $settings what is in `config.ini`
     * @param resource                $lock
     */
    public function __construct(
        public string $version,
        public array $settings,
        public Database $database,
        public Paths $paths,
        public Log $log,
        public mixed $lock,
    ) {}
}
