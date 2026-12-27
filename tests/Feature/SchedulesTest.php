<?php

namespace Tests\Feature;

use App\PiGardenScheduleException;
use App\PiGardenSocketClient;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\PanelTestCase;

class SchedulesTest extends PanelTestCase
{
    const OLD_OPEN = ['0 6 * * *', '0 20 * * *'];
    const OLD_CLOSE = ['15 6 * * *', '15 20 * * *'];

    private function item($cron)
    {
        $f = explode(' ', ltrim($cron, '#'));

        return ['min' => $f[0], 'hour' => $f[1], 'dom' => $f[2], 'month' => $f[3], 'dow' => $f[4], 'enable' => $cron[0] !== '#'];
    }

    private function save(array $open, array $close)
    {
        try {
            (new PiGardenSocketClient())->setZoneSchedules('Zona_1', array_map([$this, 'item'], $open), array_map([$this, 'item'], $close));

            return 'saved';
        } catch (PiGardenScheduleException $e) {
            return $e->getOutcome();
        }
    }

    private function row($cron)
    {
        $row = $this->item($cron);
        foreach (['min', 'hour', 'dom', 'month', 'dow'] as $field) {
            $row[$field] = "$field-".str_replace(',', ",$field-", $row[$field]);
        }
        if (!$row['enable']) {
            unset($row['enable']);
        }

        return $row;
    }

    private function assertSchedules(array $open, array $close)
    {
        $this->assertSame([$open, $close], [$this->pi->cron('open', 'Zona_1'), $this->pi->cron('close', 'Zona_1')]);
    }

    public function testTheFormSavesBothTypes()
    {
        $this->loginWith('manage cron zones');
        $this->from('/admin/zone/edit/Zona_1')->post('/admin/cron/put/Zona_1', [
            'type' => 'all',
            'open' => [0 => $this->row('0 22 * * *')],
            'close' => [0 => $this->row('20 22 1-31/2 * *'), 7 => $this->row('#5,10 23 * * 1')],
        ])->assertRedirect('/admin/zone/edit/Zona_1')->assertSessionHasNoErrors();

        $this->assertSchedules(['0 22 * * *'], ['20 22 1-31/2 * *', '#5,10 23 * * 1']);
    }

    public function testTheFormCanDeleteEverything()
    {
        $this->loginWith('manage cron zones');
        $this->post('/admin/cron/put/Zona_1', ['type' => 'all'])->assertSessionHasNoErrors();
        $this->assertSchedules([], []);
    }

    /** A page loaded before the update sends only one type as confirmed */
    public function testIncompleteOrInvalidFormsChangeNothing()
    {
        $this->loginWith('manage cron zones');
        foreach ([
            [],
            ['type' => 'open', 'open' => [$this->row('0 22 * * *')]],
            ['type' => 'all', 'open' => [['min' => 'min-0']]],
            ['type' => 'all', 'open' => 'x'],
            ['type' => 'all', 'open' => [['min' => 'min-99'] + $this->row('0 22 * * *')]],
        ] as $form) {
            $this->post('/admin/cron/put/Zona_1', $form)->assertSessionHasErrors();
        }
        $this->assertSame([], $this->pi->commands());
    }

    public function testNeedsThePermission()
    {
        $this->loginWith('start stop zones');
        $this->post('/admin/cron/put/Zona_1', ['type' => 'all'])->assertSessionHasErrors();
        $this->assertSame([], $this->pi->commands());
    }

    public function testTwoSavesOfTheSameZoneDoNotOverlap()
    {
        $this->loginWith('manage cron zones');
        $lock = Cache::lock('pigarden.schedules.Zona_1', 10);
        $lock->get();
        $this->post('/admin/cron/put/Zona_1', ['type' => 'all'])->assertSessionHasErrors();
        $this->assertSame([], $this->pi->commands());

        $lock->release();
        $this->post('/admin/cron/put/Zona_1', ['type' => 'all'])->assertSessionHasNoErrors();
    }

    public function testOpeningsAreRemovedFirstAndAddedLast()
    {
        $this->assertSame('saved', $this->save(['0 7 * * *'], ['15 7 * * *']));
        $this->assertSame([
            'status get_cron:Zona_1',
            'del_cron_open Zona_1',
            'del_cron_close Zona_1',
            'add_cron_close Zona_1 15 7 * * *',
            'add_cron_open Zona_1 0 7 * * *',
            'status get_cron:Zona_1',
        ], $this->pi->commands());
    }

    public function testNothingIsWrittenWithoutChanges()
    {
        $this->assertSame('saved', $this->save(self::OLD_OPEN, self::OLD_CLOSE));
        $this->assertSame(['status get_cron:Zona_1'], $this->pi->commands());
    }

    public function testUnchangedClosingsAreNotTouched()
    {
        $this->assertSame('saved', $this->save(['0 6 * * *'], self::OLD_CLOSE));
        $this->assertNotContains('del_cron_close Zona_1', $this->pi->commands());
        $this->assertSchedules(['0 6 * * *'], self::OLD_CLOSE);
    }

    public static function connections(): array
    {
        // 1 read, 2-3 deletions, 4-5 closings, 6 opening, 7 check
        return [[1], [2], [3], [4], [5], [6], [7]];
    }

    #[DataProvider('connections')]
    public function testADroppedConnectionIsRecovered($n)
    {
        $this->pi->drop(['at' => [$n]]);
        $this->assertSame('saved', $this->save(['0 7 * * *'], ['15 7 * * *', '30 7 * * *']));
        $this->assertSchedules(['0 7 * * *'], ['15 7 * * *', '30 7 * * *']);
    }

    /** The command was executed, only its answer was lost: no duplicates */
    #[DataProvider('connections')]
    public function testALostAnswerIsRecovered($n)
    {
        $this->pi->drop(['at' => [$n], 'late' => true]);
        $this->assertSame('saved', $this->save(['0 7 * * *'], ['15 7 * * *', '30 7 * * *']));
        $this->assertSchedules(['0 7 * * *'], ['15 7 * * *', '30 7 * * *']);
    }

    public function testThePreviousSchedulesArePutBack()
    {
        // all the three attempts fail while adding: 1 read, then 3 commands each
        $this->pi->drop(['at' => [4, 7, 10]]);
        $this->assertSame('restored', $this->save(['0 7 * * *'], ['15 7 * * *']));
        $this->assertSchedules(self::OLD_OPEN, self::OLD_CLOSE);
    }

    /** Wherever it stops for good, no opening is left without the closings */
    #[DataProvider('connections')]
    public function testNoOpeningIsLeftWithoutClosings($n)
    {
        $this->pi->drop(['from' => $n]);
        $outcome = $this->save(['0 7 * * *'], ['15 7 * * *', '30 7 * * *']);

        $open = $this->pi->cron('open', 'Zona_1');
        $close = $this->pi->cron('close', 'Zona_1');
        $this->assertTrue($open === [] || $close === self::OLD_CLOSE || $close === ['15 7 * * *', '30 7 * * *']);
        $this->assertSame([1 => 'unchanged', 7 => 'saved'][$n] ?? 'unknown', $outcome);
    }

    public function testUnreachablePiGardenLeavesTheSchedulesUnchanged()
    {
        config(['pigarden.socket_client_port' => 1]);
        $this->assertSame('unchanged', $this->save([], []));
        $this->assertSchedules(self::OLD_OPEN, self::OLD_CLOSE);
    }

    public function testTheUserIsToldHowItEnded()
    {
        $this->loginWith('manage cron zones');
        $this->pi->drop(['from' => 4]);
        $this->from('/admin/zone/edit/Zona_1')->post('/admin/cron/put/Zona_1', ['type' => 'all', 'close' => [$this->row('15 7 * * *')]])
            ->assertSessionHasErrors();
        $this->assertSame([trans('pigarden.cron.failed_unknown')], session('errors')->all());
        $this->assertNotSame('pigarden.cron.failed_unknown', trans('pigarden.cron.failed_unknown'));

        $this->pi->drop([]);
        $this->get('/admin/zone/edit/Zona_1')->assertOk()->assertSee(trans('pigarden.cron.failed_unknown'));
    }

    public function testTheZonePageHasOneSaveForBothTypes()
    {
        $this->loginWith('manage cron zones');
        $html = $this->get('/admin/zone/edit/Zona_1')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'type="submit"'));
        $this->assertStringContainsString('name="type" value="all"', $html);
        $this->assertSame(2, substr_count($html, 'class="close-row"'));
        $this->assertSame(2, substr_count($html, 'class="open-row"'));
    }
}
