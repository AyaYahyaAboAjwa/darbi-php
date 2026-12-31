<?php
// A tiny mail server for the tests: writes what it receives to a file. In "refuse" mode the login fails.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
[, $port, $inbox, $mode] = $argv;
$server = stream_socket_server("tcp://127.0.0.1:$port");
while ($client = stream_socket_accept($server, 60)) {
    fwrite($client, "220 test\r\n");
    $inMessage = false;
    while (($line = fgets($client)) !== false) {
        file_put_contents($inbox, $line, FILE_APPEND);
        if ($inMessage) {
            if ($line === ".\r\n") {
                $inMessage = false;
                fwrite($client, "250 accepted\r\n");
            }
            continue;
        }
        $command = strtoupper(substr($line, 0, 4));
        if ($command === 'AUTH') {
            // The login comes on the next line.
            fwrite($client, "334 \r\n");
            file_put_contents($inbox, fgets($client), FILE_APPEND);
        }
        fwrite($client, match ($command) {
            'EHLO' => "250-test\r\n250 AUTH PLAIN\r\n",
            'AUTH' => $mode === 'refuse' ? "535 refused\r\n" : "235 ok\r\n",
            'DATA' => "354 go on\r\n",
            'QUIT' => "221 bye\r\n",
            default => "250 ok\r\n",
        });
        $inMessage = $command === 'DATA';
    }
}
