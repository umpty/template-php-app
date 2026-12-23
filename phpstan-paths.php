<?php

declare(strict_types=1);

$paths = [__DIR__];
foreach (['bin/*', '.*.php'] as $pattern) {
    $matches = glob(__DIR__ . '/' . $pattern);
    if ($matches !== false) {
        $paths = [...$paths, ...$matches];
    }
}

return ['parameters' => ['paths' => $paths]];
