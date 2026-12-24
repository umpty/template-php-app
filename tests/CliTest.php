<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Tests;

use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use SplFileObject;
use SplTempFileObject;
use Umpty\TemplatePhpApp\Cli;

#[CoversNamespace('Umpty\TemplatePhpApp')]
final class CliTest extends SiteTestCase
{
    /**
     * @param list<string> $arguments
     */
    #[DataProvider('invocations')]
    public function testReportsResult(array $arguments, int $code, string $output, string $errors): void
    {
        self::assertSame($code, $this->execute($arguments, $written, $reported));
        self::assertStringMatchesFormat($output, $written);
        self::assertStringMatchesFormat($errors, $reported);
    }

    /**
     * @return array<non-decimal-int-string, array{list<string>, int, string, string}>
     */
    public static function invocations(): array
    {
        return [
            'help' => [['--help'], 0, "usage: %A\n", ''],
            'short help' => [['-h'], 0, "usage: %A\n", ''],
            'version' => [['--version'], 0, "%d.%d.%d\n", ''],
            'status' => [['status'], 0, "version  %s\nnotes    0\n", ''],
            'end of the options' => [['--', 'status'], 0, "version  %s\nnotes    0\n", ''],
            'help whatever follows' => [['status', '--help'], 0, "usage: %A\n", ''],
            'nothing' => [[], 2, '', "template-php-app: the command is missing\nusage: %A\n"],
            'unknown command' => [['destroy'], 2, '', "template-php-app: unexpected argument destroy\nusage: %A\n"],
            'extra argument' => [['status', 'now'], 2, '', "template-php-app: unexpected argument now\nusage: %A\n"],
            'unknown option' => [['status', '--nope'], 2, '', "template-php-app: unexpected argument --nope\nusage: %A\n"],
        ];
    }

    public function testSaysWhatIsWrong(): void
    {
        file_put_contents($this->site->directory . '/config.ini', '= broken');

        self::assertSame(1, $this->execute(['status'], $written, $reported));
        self::assertStringStartsWith('template-php-app: The settings in config.ini cannot be read.', $reported);
    }

    public function testKeepsTheExitCodeWhenErrorsCannotBeWritten(): void
    {
        $cli = new Cli($this->site->directory, new SplTempFileObject(), new SplFileObject(__FILE__));

        self::assertSame(2, $cli->run(['--nope']));
    }

    /**
     * @param list<string> $arguments
     *
     * @param-out string   $written
     * @param-out string   $reported
     */
    private function execute(array $arguments, ?string &$written, ?string &$reported): int
    {
        $output = new SplTempFileObject();
        $errors = new SplTempFileObject();
        $code = new Cli($this->site->directory, $output, $errors)->run($arguments);
        $written = self::content($output);
        $reported = self::content($errors);

        return $code;
    }

    private static function content(SplFileObject $file): string
    {
        $file->rewind();

        return (string) $file->fread(4096);
    }
}
