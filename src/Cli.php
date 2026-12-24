<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp;

use ErrorException;
use RuntimeException;
use SplFileObject;

final readonly class Cli
{
    private const string CLOSED_PIPE = PHP_OS_FAMILY === 'Windows' ? 'errno=22 ' : 'errno=32 ';
    private const string USAGE = <<<'TEXT'
        usage: template-php-app [--help] [--version] status

          status  open the data, finish an update that is waiting, and show what is there

        Run it as the user PHP runs as on the web server.

        exit codes: 0 done, 1 failed, 2 wrong usage

        example: php bin/template-php-app status

        TEXT;

    public function __construct(private string $directory, private SplFileObject $output, private SplFileObject $errors) {}

    /**
     * @param list<string> $arguments without the name of the program
     */
    public function run(array $arguments): int
    {
        try {
            $option = array_find($arguments, static fn(string $argument): bool => str_starts_with($argument, '-'));

            return match (true) {
                $option === '--help', $option === '-h' => $this->print(self::USAGE),
                $option === '--version' => $this->print(Version::CURRENT . "\n"),
                $arguments === ['status'] => $this->status(),
                $arguments === [] => $this->refuse('the command is missing'),
                default => $this->refuse('unexpected argument ' . ($option ?? ($arguments[0] === 'status' ? $arguments[1] ?? '' : $arguments[0]))),
            };
        } catch (ErrorException|RuntimeException $error) {
            if (str_contains($error->getMessage(), self::CLOSED_PIPE)) {
                return 0;
            }
            $this->errors->fwrite("template-php-app: {$error->getMessage()}\n");

            return 1;
        }
    }

    private function status(): int
    {
        $runtime = Web::installation($this->directory, Version::CURRENT)->open();

        return $this->print("version  {$runtime->version}\nnotes    " . new Notes($runtime->database)->count() . "\n");
    }

    private function print(string $text): int
    {
        $this->output->fwrite($text);

        return 0;
    }

    private function refuse(string $problem): int
    {
        $this->errors->fwrite("template-php-app: {$problem}\n" . self::USAGE);

        return 2;
    }
}
