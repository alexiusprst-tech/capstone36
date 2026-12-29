<?php

declare(strict_types=1);

/**
 * Minimal single-shot local TCP SMTP server for testing CAPS-29 post-DATA read timeout:
 * accepts EHLO/HELO, MAIL FROM, RCPT TO, DATA (354), reads full RFC-5322 message until <CR><LF>.<CR><LF>,
 * writes received message to $argv[1], and holds final 250 response until client stream times out.
 */
$captureFile = $argv[1] ?? '';
$holdMicroseconds = isset($argv[2]) ? (int) $argv[2] : 2_200_000;

$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (! is_resource($server)) {
    fwrite(STDERR, "Failed to bind SMTP fixture server: {$errstr} ({$errno})\n");
    exit(1);
}

$addr = (string) stream_socket_get_name($server, false);
$port = (int) substr((string) strrchr($addr, ':'), 1);
fwrite(STDOUT, json_encode(['port' => $port])."\n");
fflush(STDOUT);

$conn = @stream_socket_accept($server, 10);
if (! is_resource($conn)) {
    fclose($server);
    exit(1);
}

stream_set_timeout($conn, 10);
fwrite($conn, "220 localhost ESMTP CAPS29Fixture\r\n");

$inData = false;
$messageBuffer = '';

while (! feof($conn)) {
    $line = fgets($conn);
    if ($line === false) {
        break;
    }

    if (! $inData) {
        $upper = strtoupper(trim($line));
        if (str_starts_with($upper, 'EHLO') || str_starts_with($upper, 'HELO')) {
            fwrite($conn, "250 localhost\r\n");
        } elseif (str_starts_with($upper, 'MAIL FROM:')) {
            fwrite($conn, "250 2.1.0 Ok\r\n");
        } elseif (str_starts_with($upper, 'RCPT TO:')) {
            fwrite($conn, "250 2.1.5 Ok\r\n");
        } elseif ($upper === 'DATA') {
            $inData = true;
            fwrite($conn, "354 End data with <CR><LF>.<CR><LF>\r\n");
        } elseif ($upper === 'QUIT') {
            fwrite($conn, "221 2.0.0 Bye\r\n");
            break;
        } else {
            fwrite($conn, "250 Ok\r\n");
        }
        fflush($conn);

        continue;
    }

    if ($line === ".\r\n" || $line === ".\n") {
        if ($captureFile !== '') {
            file_put_contents($captureFile, $messageBuffer);
        }
        // Hold final 250 response past client's SocketStream read timeout!
        usleep($holdMicroseconds);
        break;
    }

    $messageBuffer .= $line;
}

@fclose($conn);
@fclose($server);
