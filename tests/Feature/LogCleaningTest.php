<?php

namespace Tests\Feature;

use App\Models\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\PanelTestCase;

/**
 * The routine log lines expire, all the others stay forever.
 */
class LogCleaningTest extends PanelTestCase
{
    const NOT_RAINING = ['rain', 'info', 'check_rain_sensor - now is not raining'];
    const STATUS = ['socket_server', 'info', 'socket connection from: 10.0.0.1 - command: status get_cron     '];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['pigarden.routine_log_days' => 30, 'pigarden.max_record_log' => 0]);
    }

    private function row(array $line, int $daysAgo): int
    {
        return DB::table('logs')->insertGetId([
            'type' => $line[0], 'level' => $line[1], 'message' => $line[2], 'username' => 'pi@example.test',
            'datetime_log' => now()->subDays($daysAgo), 'created_at' => now()->subDays($daysAgo),
        ]);
    }

    public function test_old_routine_lines_are_deleted_and_recent_ones_stay()
    {
        $weather = ['rain', 'info', 'check_rain_online - weather="Clear", local_epoch=-1790000000'];
        foreach ([self::NOT_RAINING, self::STATUS, $weather] as $line) {
            $this->row($line, 31);
        }
        $recent = [$this->row(self::NOT_RAINING, 29), $this->row(self::STATUS, 1), $this->row($weather, 0)];

        $this->assertSame(3, Log::pruneRoutine(30));
        $this->assertSame($recent, Log::orderBy('id')->pluck('id')->all());
    }

    public function test_everything_else_stays_forever()
    {
        $lines = [
            ['irrigate', 'info', "Solenoid 'Back' open"],
            ['irrigate', 'warning', "Solenoid 'Back' not open for rain (sensor check)"],
            ['rain', 'info', "check_rain_sensor - now it's raining (1790000000)"],
            ['rain', 'info', 'reset_last_rain_sensor_timestamp'],
            ['rain', 'error', 'check_rain_online - failed read online data'],
            ['rain', 'warning', 'check_rain_online - weather=null'],
            ['socket_server', 'info', 'socket connection from: 10.0.0.1 - command: open Back      '],
            ['socket_server', 'info', 'socket connection from: 10.0.0.1 - command: close_all disable_scheduling'],
            ['socket_server', 'info', 'start socket server with pid 12'],
            ['socket_server', 'warning', 'socket connection from: 10.0.0.1 - Bad socket server credentials - user:'],
            ['general', 'info', 'check_rain_sensor - now is not raining'],
            ['rain', 'info', 'checkXrain_sensor - now is not raining'],
            ['something new', 'info', 'message of a future version'],
        ];
        foreach ($lines as $line) {
            $this->row($line, 900);
        }

        $this->assertSame(0, Log::pruneRoutine(30));
        $this->assertSame(count($lines), Log::count());
    }

    public function test_zero_days_keeps_everything()
    {
        $this->row(self::NOT_RAINING, 900);

        $this->assertSame(0, Log::pruneRoutine(0));
        $this->assertSame(1, Log::count());
    }

    public function test_the_age_does_not_depend_on_the_clock_of_the_raspberry()
    {
        $id = $this->row(self::NOT_RAINING, 0);
        DB::table('logs')->where('id', $id)->update(['datetime_log' => '1970-01-01 00:00:00']);

        $this->assertSame(0, Log::pruneRoutine(30));
    }

    public function test_a_batch_at_a_time_then_once_a_day()
    {
        $rows = array_fill(0, 500, [
            'type' => 'rain', 'level' => 'info', 'message' => self::NOT_RAINING[2], 'username' => 'pi@example.test',
            'datetime_log' => now()->subDays(40), 'created_at' => now()->subDays(40),
        ]);
        for ($i = 0; $i < 11; $i++) {
            foreach (array_chunk($rows, 100) as $chunk) {
                DB::table('logs')->insert($chunk);
            }
        }

        $this->assertSame(Log::PRUNE_BATCH, Log::pruneRoutine(30));
        $this->assertSame(500, Log::pruneRoutine(30));

        $this->row(self::NOT_RAINING, 31);
        $this->assertSame(0, Log::pruneRoutine(30), 'it rests until the next day');
        $this->travel(25)->hours();
        $this->assertSame(1, Log::pruneRoutine(30));
    }

    private function postLog(array $line)
    {
        $user = $this->user(['api log']);
        $user->api_token = 'token-for-tests';
        $user->save();

        return $this->postJson('/api/log', [
            'api_token' => 'token-for-tests', 'type' => $line[0], 'level' => $line[1], 'message' => $line[2],
            'datetime_log' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    public function test_a_line_from_pigarden_starts_the_cleaning()
    {
        $this->row(self::NOT_RAINING, 31);
        $kept = $this->row(['irrigate', 'info', "Solenoid 'Back' open"], 31);

        $new = $this->postLog(self::NOT_RAINING)->assertStatus(201)->json('id');
        $this->assertSame([$kept, $new], Log::orderBy('id')->pluck('id')->all());
    }

    public function test_a_failed_cleaning_does_not_refuse_the_line()
    {
        $this->row(self::NOT_RAINING, 31);
        DB::statement("create trigger no_delete before delete on logs begin select raise(abort, 'disk full'); end");

        $this->postLog(self::NOT_RAINING)->assertStatus(201);
        $this->assertSame(2, Log::count());
    }
}
