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
            $end = array_search('--', $arguments, true);
            $before = $end === false ? $arguments : array_slice($arguments, 0, $end);
            $words = $end === false ? $arguments : [...$before, ...array_slice($arguments, $end + 1)];
            $option = array_find($before, static fn(string $argument): bool => str_starts_with($argument, '-'));

            return match (true) {
                $option === '--help', $option === '-h' => $this->print(self::USAGE),
                $option === '--version' => $this->print(Version::CURRENT . "\n"),
                $option !== null => $this->refuse("unexpected argument {$option}"),
                $words === [] => $this->refuse('the command is missing'),
                $words === ['status'] => $this->status(),
                default => $this->refuse('unexpected argument ' . ($words[0] === 'status' ? $words[1] ?? '' : $words[0])),
            };
        } catch (ErrorException|RuntimeException $error) {
            if (str_contains($error->getMessage(), self::CLOSED_PIPE)) {
                return 0;
            }
            $this->report("{$error->getMessage()}\n");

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
        $this->report("{$problem}\n" . self::USAGE);

        return 2;
    }

    /**
     * When stderr is closed too, the exit code is all that is left to tell.
     */
    private function report(string $text): void
    {
        try {
            $this->errors->fwrite("template-php-app: {$text}");
        } catch (ErrorException) {
            return;
        }
    }
}
