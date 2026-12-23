<?php

declare(strict_types=1);

$arguments = $_SERVER['argv'] ?? null;
$arguments = is_array($arguments) ? $arguments : [];
$file = $arguments[1] ?? null;
$floor = $arguments[2] ?? null;
if (count($arguments) !== 3 || !is_string($file) || !is_numeric($floor)) {
    fwrite(STDERR, "usage: coverage.php <clover file> <percent>\n");
    exit(2);
}

$report = is_file($file) ? simplexml_load_file($file) : false;
$metrics = $report === false ? null : $report->project?->metrics;
if ($metrics === null) {
    fwrite(STDERR, "coverage: {$file} is not a Clover report\n");
    exit(2);
}

$lines = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
$percent = $lines === 0 ? 100.0 : 100 * $covered / $lines;
if ($percent < (float) $floor) {
    fwrite(STDERR, sprintf("coverage: %.2f%% of lines is below the floor of %s%%\n", $percent, $floor));
    exit(1);
}
