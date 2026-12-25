<?php

declare(strict_types=1);

$command = [PHP_BINARY];
if (! extension_loaded('pcov')) {
    $driver = dirname(__DIR__) . '/vendor/pcov.so';
    if (! is_file($driver)) {
        fwrite(STDERR, "Enable PCOV for PHP CLI to run coverage.\n");
        exit(1);
    }
    array_push($command, '-d', "extension=$driver");
}

array_push($command, '-d', 'pcov.enabled=1', '-d', 'pcov.directory=src',
    'vendor/bin/phpunit', '--fail-on-warning', '--bootstrap', 'tests/bootstrap.php',
    '--coverage-filter', 'src', '--coverage-text', '--coverage-clover', '.coverage/clover.xml', 'tests');
exit(proc_close(proc_open($command, [STDIN, STDOUT, STDERR], $pipes)));
