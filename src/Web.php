<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp;

use Umpty\TemplatePhpApp\Platform\Front;
use Umpty\TemplatePhpApp\Platform\Installation;
use Umpty\TemplatePhpApp\Platform\Request;
use Umpty\TemplatePhpApp\Platform\Response;
use Umpty\TemplatePhpApp\Platform\Runtime;

/**
 * The program on the web. `run` keeps its parameters: after an update the previous `public/index.php` may still call it.
 */
final class Web
{
    /** The extensions of PHP that `composer.json` requires. A test compares the two, and the README names them. */
    public const array EXTENSIONS = ['mbstring', 'pdo', 'pdo_sqlite', 'Zend OPcache'];

    public static function run(string $root, string $version): void
    {
        ini_set('display_errors', '0');
        Front::failOnWarnings();
        $front = new Front($root, self::installation($root . '/var', $version));
        $request = Request::fromPhp($_SERVER, $_GET, $_POST);
        $front->send($request, $front->respond($_SERVER, $request, self::program(...)));
    }

    public static function installation(string $directory, string $version): Installation
    {
        return new Installation($directory, $version, Config::DEFAULTS, Config::RENAMED, Schema::steps(), self::EXTENSIONS);
    }

    public static function program(Runtime $runtime, Request $request): Response
    {
        return new App($runtime, $request)->respond();
    }
}
