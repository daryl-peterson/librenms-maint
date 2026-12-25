<?php

declare(strict_types=1);

$report = new DOMDocument();
$path = dirname(__DIR__) . '/.coverage/clover.xml';
if (! is_file($path) || ! $report->load($path, LIBXML_NONET)) {
    fwrite(STDERR, "Missing or invalid Clover report.\n");
    exit(1);
}

$metrics = (new DOMXPath($report))->query('/coverage/project/metrics')->item(0);
$total = (int) $metrics?->getAttribute('statements');
$covered = (int) $metrics?->getAttribute('coveredstatements');
if ($total < 1) {
    fwrite(STDERR, "No executable lines found.\n");
    exit(1);
}

$minimum = 80;
printf("Line coverage %.2f%% (%d/%d), minimum %d%%\n", 100 * $covered / $total, $covered, $total, $minimum);
exit(100 * $covered >= $minimum * $total ? 0 : 1);
