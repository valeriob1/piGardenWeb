<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\PanelTestCase;

class StatusTest extends PanelTestCase
{
    private function dashboardStatus($uri = '/jsonDashboardStatus')
    {
        return json_decode($this->get($uri)->assertOk()->getContent());
    }

    public static function parameters(): array
    {
        return [['whatever'], ['a%20b'], ['x%0D%0Aopen%20Zona_1'], ['get_cron:Zona_1'], ['get_schedule'], ['get_cron_open_in%20x'], ['get_cron_open_in%0A']];
    }

    #[DataProvider('parameters')]
    public function testOnlyTheKnownParameterIsAccepted($parameter)
    {
        $this->get("/jsonDashboardStatus/$parameter")->assertNotFound();
        $this->assertSame([], $this->pi->commands());
    }

    public function testKnownParameter()
    {
        $this->dashboardStatus();
        $this->dashboardStatus('/jsonDashboardStatus/get_cron_open_in');
        $this->assertSame(['status', 'status get_cron_open_in'], $this->pi->commands());
    }

    public function testVisitorsShareTheStatus()
    {
        for ($i = 0; $i < 10; $i++) {
            $this->dashboardStatus();
            $this->get('/')->assertOk();
        }
        $this->assertSame(['status'], $this->pi->commands());

        $this->travel(6)->seconds();
        $this->dashboardStatus();
        $this->assertCount(2, $this->pi->commands());
    }

    public function testErrorsAreSharedToo()
    {
        $this->pi->drop(['from' => 1]);
        for ($i = 0; $i < 3; $i++) {
            $this->assertNotSame('', $this->dashboardStatus()->error_html);
        }
        $this->assertCount(1, $this->pi->commands());

        config(['pigarden.socket_client_port' => 1]);
        $this->travel(6)->seconds();
        $this->assertSame('connection', $this->dashboardStatus()->error->type);
        $this->assertSame('connection', $this->dashboardStatus()->error->type);
    }

    public function testTheStateIsNewRightAfterACommand()
    {
        $this->loginWith('start stop zones');
        $this->assertSame(0, $this->dashboardStatus()->zones->Zona_1->state);
        $this->post('/admin/zone/play/Zona_1');
        $this->assertSame(1, $this->dashboardStatus()->zones->Zona_1->state);
        $this->post('/admin/zone/pause/Zona_1');
        $this->assertSame(0, $this->dashboardStatus()->zones->Zona_1->state);
    }

    public function testTheStateIsNewEvenIfTheAnswerToTheCommandWasLost()
    {
        $this->loginWith('start stop zones');
        $this->dashboardStatus();
        $this->pi->drop(['at' => [2], 'late' => true]);
        $this->post('/admin/zone/play/Zona_1');
        $this->assertSame(1, $this->dashboardStatus()->zones->Zona_1->state);
    }

    public function testRequestsAreLimited()
    {
        for ($i = 0; $i < 120; $i++) {
            $this->get('/jsonDashboardStatus');
        }
        $this->get('/jsonDashboardStatus')->assertStatus(429);
        $this->get('/')->assertStatus(429);
        $this->get('/admin/login')->assertOk();
    }

    public function testAnAdminPageAsksForTheStatusOnce()
    {
        $this->loginWith('manage setup');
        $this->get('/admin/dashboard')->assertOk()->assertSee('Zona 2');
        $this->assertSame(['status'], $this->pi->commands());

        $this->get('/admin/zone/edit/Zona_1')->assertOk()->assertSee('Zona 2');
        $this->assertCount(2, $this->pi->commands());
    }

    public function testAnAdminPageWaitsOnlyOnceForAMutePiGarden()
    {
        $this->loginWith('manage setup');
        $this->pi->drop(['from' => 1]);
        $this->get('/admin/dashboard')->assertOk()->assertSee(trans('pigarden.zones_unavailable'));
        $this->assertCount(1, $this->pi->commands());
    }

    public static function delayedStarts(): array
    {
        return [
            'weekday written by piGarden' => ['08 09 29 12 2', 'cron.dow.dow-2', '2026-12-27'],
            'weekday left out' => ['08 09 29 12 *', 'cron.dow.dow-2', '2026-12-27'],
            'next year' => ['08 09 01 01 *', 'cron.dow.dow-5', '2026-12-31'],
            'sunday' => ['08 09 27 12 *', 'cron.dow.dow-7', '2026-12-27'],
        ];
    }

    #[DataProvider('delayedStarts')]
    public function testDelayedStartTellsTheDay($cron, $day, $today)
    {
        $this->travelTo("$today 09:00:00");
        $this->pi->answerAlso(['cron_open_in' => ['open_in' => ['Zona_1' => $cron.' x open Zona_1'], 'open_in_stop' => ['Zona_1' => $cron]]]);

        $text = '09:08 ('.trans($day).')';
        $this->assertSame(
            trans('pigarden.start').": $text<br/>".trans('pigarden.end').": $text",
            $this->dashboardStatus('/jsonDashboardStatus/get_cron_open_in')->zones->Zona_1->cronOpenInText
        );
    }

    public function testUnexpectedDelayedStartIsShownEscaped()
    {
        $this->pi->answerAlso(['cron_open_in' => ['open_in' => ['Zona_1' => '* 9 <b>x</b> * *'], 'open_in_stop' => ['Zona_1' => '']]]);
        $text = $this->dashboardStatus('/jsonDashboardStatus/get_cron_open_in')->zones->Zona_1->cronOpenInText;
        $this->assertStringContainsString('&lt;b&gt;', $text);
    }

    public function testTextFromPiGardenIsEscaped()
    {
        $this->loginWith('manage setup');
        $bad = "<img src=x onerror=alert(1)> dell'orto";
        $weather = [
            'observation_epoch' => time(), 'local_tz_long' => 'Europe/Rome', 'weather' => 'Clear', 'icon_url' => 'https://x/y.gif',
            'temp_c' => 1, 'feelslike_c' => 1, 'relative_humidity' => '1%', 'wind_degrees' => '0);"><script>alert(2)</script>',
            'wind_dir' => 'N', 'wind_kph' => 1, 'wind_gust_kph' => 1, 'pressure_mb' => 1, 'dewpoint_c' => 1,
        ];
        $this->pi->answerAlso(['success' => $bad, 'last_weather_online' => $weather]);

        $html = $this->get('/admin/dashboard')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(2)', $html);
        // Alerts are shown as HTML by Backpack...
        $this->assertSame([e($bad)], \Alert::getMessages()['success']);
        // ...while the AJAX messages are plain text, escaped by base.js
        $this->assertStringContainsString("$('<div>').text(text).html()", file_get_contents(public_path('js/base.js')));
    }

    public function testAjaxMessagesArePlainText()
    {
        $this->pi->answerAlso(['success' => "Un'altra <b>zona</b>"]);
        $this->assertSame(["Un'altra <b>zona</b>"], $this->dashboardStatus()->messages->success);
    }
}
