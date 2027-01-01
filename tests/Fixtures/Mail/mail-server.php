<?php

declare(strict_types=1);

/*
 * A mail server for one test: it speaks enough SMTP to take or refuse an
 * email, over a connection it encrypts with STARTTLS, or never offers to, and
 * writes what it was told to a file.
 *
 *   php mail-server.php <certificate and key> <file to write> <takes|sign-in|sender|open>
 *
 * It prints its port once it listens, answers one connection and ends.
 */

[, $certificate, $log, $how] = $argv;
$context = stream_context_create(['ssl' => ['local_cert' => $certificate, 'verify_peer' => false]]);
$server = stream_socket_server('tcp://127.0.0.1:0', $code, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);

if ($server === false) {
    fwrite(STDERR, $error);
    exit(1);
}

echo substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1).PHP_EOL;
$client = stream_socket_accept($server, 20);

if ($client === false) {
    exit(1);
}

stream_set_timeout($client, 10);
$say = fn (string $line) => fwrite($client, $line."\r\n");
$say('220 test ESMTP');
$data = false;
$encrypted = false;

while (($line = fgets($client)) !== false) {
    file_put_contents($log, ($encrypted ? '+' : '-').$line, FILE_APPEND);
    $line = rtrim($line, "\r\n");

    if ($data) {
        if ($line === '.') {
            $data = false;
            $say('250 2.0.0 Taken');
        }

        continue;
    }

    $word = strtoupper(strtok($line, ' :') ?: '');

    if ($word === 'STARTTLS') {
        $say('220 2.0.0 Go on');

        if (stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) {
            exit(1);
        }

        $encrypted = true;

        continue;
    }

    match ($word) {
        'EHLO' => $say("250-test\r\n".($encrypted || $how === 'open' ? '250 AUTH PLAIN' : '250 STARTTLS')),
        'AUTH' => $say($how === 'sign-in' ? '535 5.7.8 Authentication credentials invalid' : '235 2.7.0 Welcome'),
        'MAIL' => $say($how === 'sender' ? '550 5.7.1 Sender address rejected: domain not verified' : '250 2.1.0 Ok'),
        'DATA' => $say('354 Go on'),
        'QUIT' => $say('221 2.0.0 Bye'),
        default => $say('250 2.0.0 Ok'),
    };

    $data = $word === 'DATA';

    if ($word === 'QUIT') {
        break;
    }
}
