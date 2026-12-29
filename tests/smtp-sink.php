<?php

declare(strict_types=1);

/** Minimal SMTP server for tests: php tests/smtp-sink.php <port> <file>. Appends every message to <file>. */

$server = stream_socket_server('tcp://127.0.0.1:' . (int) $argv[1]) ?: exit(1);
while ($c = @stream_socket_accept($server, 120)) {
    fwrite($c, "220 test\r\n");
    while (($line = fgets($c)) !== false) {
        $verb = strtoupper(substr($line, 0, 4));
        if ($verb === 'DATA') {
            fwrite($c, "354 go\r\n");
            $body = '';
            while (($line = fgets($c)) !== false && $line !== ".\r\n") {
                $body .= $line;
            }
            file_put_contents($argv[2], $body . "\n=====\n", FILE_APPEND);
        }
        fwrite($c, $verb === 'QUIT' ? "221 bye\r\n" : "250 ok\r\n");
        if ($verb === 'QUIT') {
            break;
        }
    }
    fclose($c);
}
