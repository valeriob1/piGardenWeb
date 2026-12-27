<?php

/*
 * Fake piGarden socket server for the tests: same protocol, no valve.
 * Usage: php fake-pigarden-server.php <directory>
 *
 * It listens on a free port of 127.0.0.1, written to <directory>/port. The other
 * files: log (one line per command received), state.json (zones and crontab),
 * drop (JSON list of the connections to cut before answering, or "from" => n).
 */

$dir = $argv[1];
$server = stream_socket_server('tcp://127.0.0.1:0');
file_put_contents("$dir/port.tmp", substr(strrchr(stream_socket_get_name($server, false), ':'), 1));
rename("$dir/port.tmp", "$dir/port");

$count = 0;
while (is_dir($dir)) {
    $socket = @stream_socket_accept($server, 1);
    if (!$socket) {
        continue;
    }
    $line = trim((string) fgets($socket));
    $count++;

    $state = json_decode(file_get_contents("$dir/state.json"), true);
    $drop = json_decode((string) @file_get_contents("$dir/drop"), true) ?: [];
    $dropped = in_array($count, $drop['at'] ?? [], true) || $count >= ($drop['from'] ?? PHP_INT_MAX);
    file_put_contents("$dir/log", ($dropped ? 'DROPPED ' : '').$line."\n", FILE_APPEND);
    if ($dropped && empty($drop['late'])) {
        fclose($socket);
        continue;
    }

    $a = preg_split('/\s+/', $line);
    $answer = [];
    switch ($a[0]) {
        case 'open':
            $state['zones'][$a[1]] = 1;
            $answer['success'] = 'Solenoid open';
            break;
        case 'close':
            $state['zones'][$a[1]] = 0;
            $answer['success'] = 'Solenoid close';
            break;
        case 'close_all':
            $state['zones'] = array_map(fn () => 0, $state['zones']);
            break;
        case 'open_in':
            $state['open_in'][$a[3]] = '08 09 29 12 *';
            $state['open_in_stop'][$a[3]] = '18 09 29 12 *';
            break;
        case 'del_cron_open_in':
            $state['open_in'][$a[1]] = $state['open_in_stop'][$a[1]] = '';
            break;
        case 'del_cron_open':
        case 'del_cron_close':
            $state['cron'][substr($a[0], 9)][$a[1]] = [];
            break;
        case 'add_cron_open':
        case 'add_cron_close':
            $type = substr($a[0], 9);
            $state['cron'][$type][$a[1]][] = (($a[7] ?? '') === 'disabled' ? '#' : '')
                .implode(' ', array_slice($a, 2, 5))." /home/pi/piGarden/piGarden.sh $type $a[1]";
            break;
        case 'status':
        case 'cron_enable_all_open_close':
        case 'reboot':
        case 'poweroff':
            break;
        default:
            fwrite($socket, '{"error":{"code":0,"description":"invalid command"}}');
            fclose($socket);
            continue 2;
    }
    file_put_contents("$dir/state.json", json_encode($state));
    if ($dropped) {
        fclose($socket); // executed, but the answer is lost
        continue;
    }

    $zones = [];
    foreach ($state['zones'] as $name => $open) {
        $zones[$name] = ['name' => $name, 'state' => $open];
    }
    $answer += [
        'version' => ['ver' => 0, 'sub' => 6, 'rel' => 4],
        'error' => ['code' => 0, 'description' => ''],
        'zones' => $zones,
        'timestamp' => time(),
        'last_rain_sensor' => '',
        'last_rain_online' => '',
        'last_weather_online' => '',
        'cron' => (object) [],
        'cron_open_in' => (object) [],
    ];
    if (strpos($line, 'get_cron:') !== false) {
        $join = fn ($zones) => array_map(fn ($lines) => implode('%%', $lines), $zones);
        $answer['cron'] = ['open' => $join($state['cron']['open']), 'close' => $join($state['cron']['close'])];
    }
    if (strpos($line, 'open_in') !== false) {
        $answer['cron_open_in'] = ['open_in' => (object) $state['open_in'], 'open_in_stop' => (object) $state['open_in_stop']];
    }
    fwrite($socket, json_encode(array_merge($answer, $state['extra'])));
    fclose($socket);
}
