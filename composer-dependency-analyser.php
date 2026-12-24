<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;

$configuration = new Configuration();
foreach (['bin/*', 'config', 'public'] as $pattern) {
    $matches = glob(__DIR__ . '/' . $pattern);
    if ($matches !== false) {
        $configuration->addPathsToScan($matches, isDev: false);
    }
}
if (is_dir(__DIR__ . '/tests/browser')) {
    $configuration->addPathToExclude(__DIR__ . '/tests/browser');
}

return $configuration;
