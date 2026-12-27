<?php

/** Minimal SMTP server for one conversation. Prints its port when ready. */
$mode = $argv[1];
$server = stream_socket_server('tcp://127.0.0.1:0');
echo substr(strrchr(stream_socket_get_name($server, false), ':'), 1)."\n";

$client = stream_socket_accept($server, 20);
$say = fn (string $line) => fwrite($client, $line."\r\n");
$say('220 test');

while (($line = fgets($client)) !== false) {
    $command = strtoupper(substr(trim($line), 0, 4));

    if ($command === 'DATA') {
        $say('354 go');
        while (($data = fgets($client)) !== false && rtrim($data) !== '.') {
        }

        if ($mode === 'drop') {
            exit;
        }

        $say(match ($mode) {
            'tempfail' => '451 later', 'reject' => '554 no', default => '250 ok queued as 123',
        });
    } elseif ($command === 'QUIT') {
        $say('221 bye');
        exit;
    } else {
        $say('250 ok');
    }
}
