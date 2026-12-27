<?php
/**
 * Created by PhpStorm.
 * User: david
 * Date: 16/08/16
 * Time: 16.36
 */

namespace App;


use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PiGardenSocketClient {

    protected $ip;
    protected $port;
    protected $socket;

    /**
     * "host:port" that proved unreachable during this request. A single page
     * builds the status more than once (controller + the zones in the sidebar);
     * without this, each of those calls would pay the connect timeout again.
     * Keyed by target so a config change is retried rather than stuck.
     *
     * @var string|null
     */
    protected static $unreachableTarget = null;

    /**
     * Last status piGarden answered during this request, and the transport error
     * if the last attempt failed. Static because the controller and the sidebar
     * each build their own client: without this every admin page asked for the
     * status twice.
     *
     * @var \stdClass|null
     */
    protected static $lastStatus = null;

    /** @var Exception|null */
    protected static $lastError = null;

    /** Attempts to save the schedules of a zone, and then to put the old ones back */
    const SAVE_ATTEMPTS = 3;
    const RESTORE_ATTEMPTS = 2;

    /** Cache key: changes at every command, so older shared answers are never read again */
    const STATUS_VERSION_KEY = 'pigarden.status.version';

    public function __construct()
    {
        $this->ip = config('pigarden.socket_client_ip');
        $this->port = config('pigarden.socket_client_port');
    }

    /**
     * Forget what this request learned about piGarden: the next command really
     * tries to connect.
     */
    public static function forgetRequestState()
    {
        static::$unreachableTarget = null;
        static::$lastStatus = null;
        static::$lastError = null;
    }

    /**
     * Open the socket connection
     */
    protected  function open()
    {
        $target = $this->ip.':'.$this->port;

        if (static::$unreachableTarget === $target) {
            throw new PiGardenConnectionException("piGarden is unreachable at {$target}", 0, $target);
        }

        $connectTimeout = (float) config('pigarden.socket_client_connect_timeout', 5);

        $this->socket = @stream_socket_client("tcp://".$target, $errno, $errstr, $connectTimeout);
        if (!$this->socket) {
            // Remember it for the rest of the request so sibling calls fail instantly
            static::$unreachableTarget = $target;
            throw new PiGardenConnectionException($errstr ?: 'Connection failed', $errno, $target);
        }

        // Timeout on read/write: without it a stalled socket server hangs the web request forever
        stream_set_timeout($this->socket, (int) config('pigarden.socket_client_read_timeout', 15));
    }

    /**
     * Close the socket connection
     */
    protected  function close()
    {
        if ( $this->socket )
        {
            fclose($this->socket);
            $this->socket = null;
        }
    }

    /**
     * Validate a zone alias before interpolating it into the line-based socket protocol:
     * spaces or CR/LF inside an alias would inject extra tokens into the command
     * @param $zone string
     * @return string the validated zone
     * @throws Exception
     */
    protected function validateZone($zone)
    {
        if (!is_string($zone) || $zone === '' || !preg_match('/^[A-Za-z0-9_.\-]+$/', $zone)) {
            throw new Exception("Invalid zone name");
        }
        return $zone;
    }

    /**
     * Get stream from socket
     * @throws Exception
     * @return string
     */
    protected  function get()
    {
        if ( !$this->socket )
        {
            throw new Exception("No socket exists");
        }

        $in = "";
        while (!feof($this->socket)) {
            $chunk = fgets($this->socket, 1024);
            if ($chunk === false) {
                // read failed or timed out: stop instead of spinning forever on a stalled socket
                $meta = stream_get_meta_data($this->socket);
                if (!empty($meta['timed_out'])) {
                    throw new Exception("Socket read timeout");
                }
                break;
            }
            $in .= $chunk;
        }
        return $in;
    }

    /**
     * Write stream to socket
     * @param $out string
     * @throws Exception
     */
    protected  function put($out)
    {
        if ( !$this->socket )
        {
            throw new Exception("No socket exists");
        }
        if( fwrite($this->socket, $out."\r\n") == false )
        {
            throw new Exception("Socket read error");
        }
    }

    /**
     * Add credentials for socket server to commend string
     * @param $command
     * @return string
     */
    protected function addCredentialsToCommand($command) {
        $user = config('pigarden.socket_client_user');
        $pwd = config('pigarden.socket_client_pwd');
        if ( !empty($user) && !empty($pwd) ){
            $command = "$user\r\n$pwd\r\n$command";
        }

        return $command;
    }

    /**
     * @param $command
     * @param $getPrevRequest boolean accept the status already received during this request
     * @return mixed|string
     * @throws Exception
     */
    protected  function execCommand($command, $getPrevRequest=false)
    {
        if ($getPrevRequest) {
            if (static::$lastError) {
                throw static::$lastError;
            }
            if (static::$lastStatus) {
                return static::$lastStatus;
            }
        }

        if ($command === 'status' || strpos($command, 'status ') === 0) {
            return $this->parseResponse($this->request($command));
        }

        // Before, because the zones may change from now on; after (also on
        // errors: the valve may have moved anyway), for a status read meanwhile
        $this->forgetSharedStatus();
        try {
            return $this->parseResponse($this->request($command));
        } finally {
            $this->forgetSharedStatus();
        }
    }

    /**
     * Send a command and return the raw answer
     * @param $command string
     * @return string
     * @throws Exception
     */
    protected function request($command)
    {
        static::$lastStatus = null;
        static::$lastError = null;

        try {
            $this->open();
            $this->put($this->addCredentialsToCommand($command));
            $json_response = $this->get();
            if (!$json_response)
            {
                throw new Exception("Invalid socket client response");
            }
        } catch (Exception $e) {
            static::$lastError = $e;
            throw $e;
        } finally {
            // Always release the socket, also on error paths: without this every failed
            // request leaked a connection until the end of the php process
            $this->close();
        }

        return $json_response;
    }

    /**
     * Decode an answer and check that it is not an error
     * @param $json_response string
     * @return mixed
     * @throws Exception
     */
    protected function parseResponse($json_response)
    {
        $response = json_decode($json_response);
        if( $response === null)
        {
            throw new Exception("Invalid json socket client response");
        }

        if (property_exists($response, "error") && $response->error->description)
        {
            throw new Exception($response->error->description, $response->error->code);
        }

        if (property_exists($response, "version") && ($response->version->ver != config('pigarden.pigarden_version_support.ver') || $response->version->sub != config('pigarden.pigarden_version_support.sub') )  )
        {
            throw new Exception("Invalid version of piGarden (required version ".config('pigarden.pigarden_version_support.ver').'.'.config('pigarden.pigarden_version_support.sub').".* )");
        }

        if (property_exists($response, "zones")) {
            static::$lastStatus = $response;
        }

        return $response;
    }

    /**
     * @param array|null $additionalParameters
     * @return string
     */
    protected function statusCommand($additionalParameters)
    {
        return empty($additionalParameters) ? 'status' : 'status '.implode(' ', $additionalParameters);
    }

    /**
     * @return mixed|string
     * @param array|null $additionalParameters
     * @param boolean $getPrevRequest
     * @throws Exception
     */
    public function getStatus($additionalParameters=null, $getPrevRequest=false)
    {
        return $this->execCommand($this->statusCommand($additionalParameters), $getPrevRequest);
    }

    /**
     * Status shared for a few seconds between all visitors, for the pages that
     * need no login: building it is slow on a small Raspberry, so the number of
     * requests must not depend on how many people (or bots) are watching.
     *
     * One request at a time asks piGarden, the others wait for its answer. Errors
     * are shared too, or with piGarden down each of them would wait in turn.
     * Every command discards the shared status (see forgetSharedStatus).
     *
     * @param array|null $additionalParameters
     * @return mixed|string
     * @throws Exception
     */
    public function getSharedStatus($additionalParameters=null)
    {
        $seconds = (int) config('pigarden.status_cache_seconds', 5);
        if ($seconds <= 0) {
            return $this->getStatus($additionalParameters);
        }

        $command = $this->statusCommand($additionalParameters);
        $answer = Cache::get($this->sharedStatusKey($command));

        if ($answer === null) {
            $wait = (int) ceil(config('pigarden.socket_client_connect_timeout', 5) + config('pigarden.socket_client_read_timeout', 15));
            $lock = Cache::lock('pigarden.status.lock.'.$command, $wait + 5);
            try {
                $lock->block($wait);
            } catch (LockTimeoutException $e) {
                $lock = null;
            }

            try {
                // The key is computed before asking: if a command runs meanwhile,
                // this answer is stored where nobody will look for it
                $key = $this->sharedStatusKey($command);
                $answer = Cache::get($key);
                if ($answer === null) {
                    try {
                        $answer = ['json' => $this->request($command)];
                    } catch (Exception $e) {
                        $answer = [
                            'message' => $e->getMessage(),
                            'code' => $e->getCode(),
                            'target' => $e instanceof PiGardenConnectionException ? $e->getTarget() : null,
                        ];
                    }
                    Cache::put($key, $answer, $seconds);
                }
            } finally {
                if ($lock) {
                    $lock->release();
                }
            }
        }

        if (isset($answer['json'])) {
            return $this->parseResponse($answer['json']);
        }
        throw $answer['target'] !== null
            ? new PiGardenConnectionException($answer['message'], $answer['code'], $answer['target'])
            : new Exception($answer['message'], $answer['code']);
    }

    protected function sharedStatusKey($command)
    {
        return 'pigarden.status.'.Cache::get(self::STATUS_VERSION_KEY, '0').'.'.$command;
    }

    protected function forgetSharedStatus()
    {
        Cache::forever(self::STATUS_VERSION_KEY, Str::random(16));
    }

    /**
     * @param $zone string
     * @param bool $force
     * @return mixed|string
     * @throws Exception
     */
    public function zoneOpen( $zone, $force=false )
    {
        return $this->execCommand('open '.$this->validateZone($zone).($force ? ' force' : ''));
    }

    /**
     * @param $zone string
     * @param int $start
     * @param int $length
     * @param bool $force
     * @throws Exception
     * @return mixed|string
     */
    public function zoneOpenIn( $zone, $start, $length, $force=false )
    {
        return $this->execCommand('open_in '.(int)$start.' '.(int)$length.' '.$this->validateZone($zone).($force ? ' force' : ''));
    }

    /**
     * @param $zone
     * @return mixed|string
     * @throws Exception
     */
    public function zoneOpenInCancel( $zone ){
        return $this->execCommand('del_cron_open_in '.$this->validateZone($zone));
    }

    /**
     * @param $zone
     * @return mixed|string
     * @throws Exception
     */
    public function zoneClose( $zone )
    {
        return $this->execCommand('close '.$this->validateZone($zone));
    }

    /**
     * @param boolean $disable_scheduling
     * @return mixed|string
     * @throws Exception
     */
    public function zoneCloseAll( $disable_scheduling=false )
    {
        return $this->execCommand('close_all'.($disable_scheduling ? ' disable_scheduling' : ''));
    }

    /**
     * @return mixed|string
     * @throws Exception
     */
    public function zoneAllCronEnable()
    {
        return $this->execCommand('cron_enable_all_open_close');
    }

    /**
     * @return mixed|string
     * @throws Exception
     */
    public function reboot( )
    {
        return $this->execCommand('reboot');
    }

    /**
     * @return mixed|string
     * @throws Exception
     */
    public function poweroff( )
    {
        return $this->execCommand('poweroff');
    }

    /**
     * @param $zone
     * @return mixed|string
     * @throws Exception
     */
    public function delCronOpen( $zone )
    {
        return $this->execCommand('del_cron_open '.$this->validateZone($zone));
    }

    /**
     * @param $zone
     * @return mixed|string
     * @throws Exception
     */
    public function delCronClose( $zone )
    {
        return $this->execCommand('del_cron_close '.$this->validateZone($zone));
    }

    /**
     * @param $zone
     * @param $min
     * @param $hour
     * @param $dom
     * @param $month
     * @param $dow
     * @param $enabled
     * @return mixed|string
     * @throws Exception
     */
    public function addCronOpen( $zone, $min, $hour, $dom, $month, $dow, $enabled)
    {
        $zone = $this->validateZone($zone);
        $disabled = $enabled ? '' : 'disabled';
        return $this->execCommand("add_cron_open $zone $min $hour $dom $month $dow $disabled");
    }

    /**
     * @param $zone
     * @param $min
     * @param $hour
     * @param $dom
     * @param $month
     * @param $dow
     * @param $enabled
     * @return mixed|string
     * @throws Exception
     */
    public function addCronClose( $zone, $min, $hour, $dom, $month, $dow, $enabled)
    {
        $zone = $this->validateZone($zone);
        $disabled = $enabled ? '' : 'disabled';
        return $this->execCommand("add_cron_close $zone $min $hour $dom $month $dow $disabled");
    }

    /**
     * Schedules of a zone as stored on piGarden
     * @param $zone string
     * @return array ['open' => [...], 'close' => [...]], items as in setZoneSchedules
     * @throws Exception
     */
    public function getZoneSchedules( $zone )
    {
        $zone = $this->validateZone($zone);
        $status = $this->execCommand("status get_cron:$zone");

        $schedules = [];
        foreach (['open', 'close'] as $type) {
            // Without this check "not received" would look like "no schedules"
            if (!isset($status->cron->$type->$zone)) {
                throw new Exception("Schedules missing in the piGarden response");
            }
            $schedules[$type] = [];
            foreach (explode('%%', $status->cron->$type->$zone) as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                $f = explode(' ', CronHelper::normalize(ltrim($line, '#')));
                $schedules[$type][] = [
                    'min' => $f[0], 'hour' => $f[1], 'dom' => $f[2], 'month' => $f[3], 'dow' => $f[4],
                    'enable' => $line[0] !== '#',
                ];
            }
        }

        return $schedules;
    }

    /**
     * Replace the opening and closing schedules of a zone.
     *
     * piGarden can only delete all the schedules of a type and add them one by
     * one, each with its own connection, so a drop halfway leaves them
     * incomplete. The whole sequence is therefore repeated and, if it never
     * succeeds, the previous schedules are put back.
     *
     * @param $zone string
     * @param $open array of ['min','hour','dom','month','dow','enable']
     * @param $close array
     * @throws PiGardenScheduleException which tells in what state the schedules are
     */
    public function setZoneSchedules( $zone, array $open, array $close )
    {
        $zone = $this->validateZone($zone);
        $wanted = ['open' => $open, 'close' => $close];

        try {
            $previous = $this->attempt(self::SAVE_ATTEMPTS, function () use ($zone) {
                return $this->getZoneSchedules($zone);
            });
        } catch (Exception $e) {
            throw new PiGardenScheduleException(PiGardenScheduleException::UNCHANGED, $e);
        }

        if ($this->sameSchedules($previous, $wanted)) {
            return;
        }

        // Closings that do not change are not touched, but only at the first
        // attempt: after a failure what piGarden holds is no longer known
        $keepClose = $this->sameSchedules(['close' => $previous['close']], ['close' => $close]);
        $touched = false;

        try {
            $this->attempt(self::SAVE_ATTEMPTS, function () use ($zone, $wanted, &$keepClose, &$touched) {
                $keep = $keepClose;
                $keepClose = false;
                $this->writeSchedules($zone, $wanted, $keep, $touched);
            });
        } catch (Exception $e) {
            if (!$touched) {
                throw new PiGardenScheduleException(PiGardenScheduleException::UNCHANGED, $e);
            }
            try {
                $this->attempt(self::RESTORE_ATTEMPTS, function () use ($zone, $previous, &$touched) {
                    $this->writeSchedules($zone, $previous, false, $touched);
                });
            } catch (Exception $e2) {
                throw new PiGardenScheduleException(PiGardenScheduleException::UNKNOWN, $e);
            }
            throw new PiGardenScheduleException(PiGardenScheduleException::RESTORED, $e);
        }
    }

    /**
     * Openings are removed first and added last: wherever the sequence stops, no
     * opening is left without its closing.
     * @param $touched boolean set once a command may have reached piGarden
     * @throws Exception
     */
    protected function writeSchedules( $zone, array $schedules, $keepClose, &$touched )
    {
        $run = function ($method, ...$arguments) use (&$touched) {
            try {
                $this->$method(...$arguments);
                $touched = true;
            } catch (PiGardenConnectionException $e) {
                throw $e;
            } catch (Exception $e) {
                $touched = true;
                throw $e;
            }
        };

        $run('delCronOpen', $zone);
        if (!$keepClose) {
            $run('delCronClose', $zone);
            foreach ($schedules['close'] as $s) {
                $run('addCronClose', $zone, $s['min'], $s['hour'], $s['dom'], $s['month'], $s['dow'], $s['enable']);
            }
        }
        foreach ($schedules['open'] as $s) {
            $run('addCronOpen', $zone, $s['min'], $s['hour'], $s['dom'], $s['month'], $s['dow'], $s['enable']);
        }

        // A command whose answer got lost may have run late, after the next
        // attempt had started: read back what is really there
        try {
            $now = $this->getZoneSchedules($zone);
        } catch (Exception $e) {
            return; // every command was confirmed, only the check is missing
        }
        if (!$this->sameSchedules($now, $schedules)) {
            throw new Exception("Schedules on piGarden differ from the saved ones");
        }
    }

    /**
     * Compare schedules regardless of their order
     */
    protected function sameSchedules( array $a, array $b )
    {
        $normalize = function ($schedules) {
            return array_map(function ($items) {
                $items = array_map(function ($s) {
                    return ($s['enable'] ? '' : '#')."{$s['min']} {$s['hour']} {$s['dom']} {$s['month']} {$s['dow']}";
                }, $items);
                sort($items);
                return $items;
            }, $schedules);
        };

        return $normalize($a) == $normalize($b);
    }

    /**
     * Run $callback until it succeeds, at most $times times
     * @return mixed
     * @throws Exception the last error
     */
    protected function attempt( $times, callable $callback )
    {
        for ($i = 1; ; $i++) {
            // Otherwise the first failed connection would make all the others fail
            static::forgetRequestState();
            try {
                return $callback();
            } catch (Exception $e) {
                if ($i >= $times) {
                    throw $e;
                }
                sleep((int) config('pigarden.schedule_retry_delay', 2));
            }
        }
    }

    /**
     * @return mixed|string
     * @throws Exception
     */
    public function setGeneralCron(){
        return $this->execCommand("set_general_cron set_cron_init set_cron_start_socket_server set_cron_check_rain_sensor set_cron_check_rain_online set_cron_close_all_for_rain");
    }


    /**
     * Set multiple schedule of piGardenSched
     * @param $zone string
     * @param $duration integer
     * @param $time array
     * @param $frequency integer
     * @param $seq array
     * @return mixed|string
     * @throws Exception
     */
    public function setSchedule( $zone, $duration, $time, $frequency, $seq=null ) {

        $this->delSchedule( $zone );
        if(is_array($time) && !empty($time)){
            $first = true;
            foreach($time as $t){
                if($first) {
                    $first = false;
                    $this->addSchedule( $zone, $duration, $t, $frequency );
                } else {
                    $this->addTimeSchedule( $zone, $t );
                }
            }

            if(is_array($seq) && !empty($seq)) {
                array_unshift($seq, $zone);
                $this->seqSchedule( $seq );
            }
        }

    }

    /**
     * @param $zone
     * @return mixed|string
     * @throws Exception
     */
    public function delSchedule( $zone )
    {
        return $this->execCommand('cmd_pigardensched del '.$this->validateZone($zone));
    }

    /**
     * @param $zone string
     * @param $duration integer
     * @param $time string
     * @param $frequency integer
     * @return mixed|string
     * @throws Exception
     */
    public function addSchedule( $zone, $duration, $time, $frequency )
    {
        $zone = $this->validateZone($zone);
        return $this->execCommand("cmd_pigardensched add $zone $duration $time $frequency");
    }

    /**
     * @param $zone string
     * @param $time string
     * @return mixed|string
     * @throws Exception
     */
    public function addTimeSchedule( $zone, $time )
    {
        $zone = $this->validateZone($zone);
        return $this->execCommand("cmd_pigardensched add_time $zone $time");
    }

    /**
     * @param $seq array
     * @return mixed|string
     * @throws Exception
     */
    public function seqSchedule( $seq )
    {
        return $this->execCommand('cmd_pigardensched seq '.implode(' ', $seq));
    }



}
