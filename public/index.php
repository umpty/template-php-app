<?php

declare(strict_types=1);

use Umpty\TemplatePhpApp\Platform\Autoloader;
use Umpty\TemplatePhpApp\Platform\Release;
use Umpty\TemplatePhpApp\Version;
use Umpty\TemplatePhpApp\Web;

// An older PHP has to be able to read this file, or nobody sees the message. Nothing newer than PHP 7.0 in here.
if (version_compare(PHP_VERSION, '8.5.0', '<')) {
    http_response_code(503);
    header('Content-Type: text/plain');
    exit('This program needs PHP 8.5 or newer. The server runs ' . PHP_VERSION . ".\n");
}

try {
    require_once dirname(__DIR__) . '/src/Platform/Autoloader.php';
    Autoloader::register();
    Web::run(dirname(__DIR__), Release::prepare(dirname(__DIR__), Version::CURRENT, time()));
} catch (Throwable $error) {
    error_log($error->getMessage() . ' in ' . $error->getFile() . ':' . $error->getLine());
    http_response_code(503);
    header('Content-Type: text/plain');
    header('Retry-After: 2');
    header('Refresh: 2');
    exit("An update is being put in place, or a file of the program is missing. Try again in a moment.\n");
}
