<?php

$environment = getenv();
$environment['PELLEGRINA_MAILING_DB_HOST'] = '!';
$process = proc_open(
    [PHP_BINARY, '-d', 'xdebug.mode=off', '-d', 'error_log=php://stderr', __DIR__ . '/mailing_worker.php'],
    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes,
    null,
    $environment
);
if (!is_resource($process)) throw new RuntimeException('Mailingwerker kon niet worden gestart.');

$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);

if ($exitCode !== 1 || !str_contains($output, 'Mailingwerker mislukt:')
    || !str_contains($output, 'SQLSTATE[HY000] [2002]')
    || str_contains($output, 'Undefined variable')
    || str_contains($output, 'must be of type PDO')
    || str_contains($output, 'Notice:')) {
    throw new RuntimeException('Verbindingsfout niet correct afgehandeld: ' . $output);
}

echo "Mailingwerker-verbindingsfout correct afgehandeld.\n";
