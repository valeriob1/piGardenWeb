<?php

namespace Tests;

use Illuminate\Support\Facades\File;

/**
 * Starts tests/fake-pigarden-server.php and points the panel to it.
 */
class FakePiGarden
{
    private $dir;
    private $process;

    public function __construct(array $state = [])
    {
        $this->dir = sys_get_temp_dir().'/fake-pigarden-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
        $this->setState($state + [
            'zones' => ['Zona_1' => 0, 'Zona_2' => 0],
            'cron' => [
                'open' => ['Zona_1' => ['0 6 * * * x open Zona_1', '0 20 * * * x open Zona_1'], 'Zona_2' => []],
                'close' => ['Zona_1' => ['15 6 * * * x close Zona_1', '15 20 * * * x close Zona_1'], 'Zona_2' => []],
            ],
            'open_in' => [],
            'open_in_stop' => [],
            'extra' => [],
        ]);

        $this->process = proc_open(
            [PHP_BINARY, __DIR__.'/fake-pigarden-server.php', $this->dir],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', $this->dir.'/errors', 'w']],
            $pipes
        );
        for ($i = 0; $i < 200 && !is_file($this->dir.'/port'); $i++) {
            usleep(25000);
        }

        config([
            'pigarden.socket_client_ip' => '127.0.0.1',
            'pigarden.socket_client_port' => (int) file_get_contents($this->dir.'/port'),
        ]);
    }

    public function stop()
    {
        proc_terminate($this->process);
        proc_close($this->process);
        File::deleteDirectory($this->dir);
    }

    /** ['at' => [2, 5]] or ['from' => 3]: connections to cut; 'late' => true runs them anyway */
    public function drop(array $rule)
    {
        file_put_contents($this->dir.'/drop', json_encode($rule));
    }

    /** Commands received so far; the ones cut by drop() start with "DROPPED" */
    public function commands(): array
    {
        return is_file($this->dir.'/log') ? file($this->dir.'/log', FILE_IGNORE_NEW_LINES) : [];
    }

    public function state(): array
    {
        return json_decode(file_get_contents($this->dir.'/state.json'), true);
    }

    public function setState(array $state)
    {
        file_put_contents($this->dir.'/state.json', json_encode($state));
    }

    /** Fields added to every answer */
    public function answerAlso(array $extra)
    {
        $this->setState(['extra' => $extra] + $this->state());
    }

    /** e.g. ['0 6 * * *', '#0 20 * * *'] */
    public function cron($type, $zone): array
    {
        return array_map(fn ($line) => implode(' ', array_slice(explode(' ', $line), 0, 5)), $this->state()['cron'][$type][$zone]);
    }
}
