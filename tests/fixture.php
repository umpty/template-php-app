<?php

declare(strict_types=1);

use Umpty\TemplatePhpApp\Notes;
use Umpty\TemplatePhpApp\Schema;
use Umpty\TemplatePhpApp\Tests\Site;

require dirname(__DIR__) . '/vendor/autoload.php';

$target = __DIR__ . '/fixtures/format-' . array_key_last(Schema::steps());
if (is_dir($target)) {
    fwrite(STDERR, "{$target} exists. The data of a format that was released does not change.\n");
    exit(1);
}

$site = new Site();
foreach (["\u{e9}t\u{e9} <b>bold</b> & \"quoted\"", '100% of it', "\u{1f600}"] as $number => $text) {
    $site->request('POST', '/', ['text' => $text], Site::NOW + $number * 86400);
}
$settings = $site->directory . '/config.ini';
file_put_contents($settings, "; a remark of the owner\n" . str_replace('"template-php-app"', '"Pantry"', (string) file_get_contents($settings)));
Site::copy($site->directory, $target);
unlink($target . '/lock');
unlink($target . '/lock-entrance');
file_put_contents($target . '/content.json', json_encode(new Notes($site->database())->latest(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
$site->remove();
