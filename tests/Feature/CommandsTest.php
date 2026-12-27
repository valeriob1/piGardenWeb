<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\PanelTestCase;

/**
 * Commands that move valves or stop the Raspberry: POST with the CSRF token only.
 */
class CommandsTest extends PanelTestCase
{
    const ALL = ['start stop zones', 'manage cron zones', 'shutdown restart'];

    public static function commands(): array
    {
        return [
            ['zone/play/Zona_1', 'open Zona_1'],
            ['zone/play/Zona_1/force', 'open Zona_1 force'],
            ['zone/play_in/Zona_1/5/10', 'open_in 5 10 Zona_1'],
            ['zone/play_in/Zona_1/5/10/force', 'open_in 5 10 Zona_1 force'],
            ['zone/play_in_cancel/Zona_1', 'del_cron_open_in Zona_1'],
            ['zone/pause/Zona_1', 'close Zona_1'],
            ['zone/all_stop', 'close_all'],
            ['zone/all_stop/disable_scheduling', 'close_all disable_scheduling'],
            ['zone/all_enable_cron', 'cron_enable_all_open_close'],
            ['reboot', 'reboot'],
            ['poweroff', 'poweroff'],
        ];
    }

    #[DataProvider('commands')]
    public function testGetDoesNothing($uri, $command)
    {
        $this->loginWith(...self::ALL);

        $this->get("/admin/$uri")->assertRedirect('/admin/dashboard');
        $this->assertSame([], $this->pi->commands());
    }

    #[DataProvider('commands')]
    public function testPostSendsTheCommand($uri, $command)
    {
        $this->loginWith(...self::ALL);
        $this->enforceCsrf();

        $this->withSession(['_token' => 'good'])->post("/admin/$uri", ['_token' => 'good'])->assertRedirect();
        $this->assertSame([$command], $this->pi->commands());
    }

    #[DataProvider('commands')]
    public function testPostWithoutTokenIsRefused($uri, $command)
    {
        $this->loginWith(...self::ALL);
        $this->enforceCsrf();

        $this->withSession(['_token' => 'good'])->post("/admin/$uri")->assertStatus(419);
        $this->assertSame([], $this->pi->commands());
    }

    public function testCommandsStillNeedThePermission()
    {
        $this->loginWith();
        foreach (self::commands() as [$uri]) {
            $this->post("/admin/$uri");
        }
        $this->assertSame([], $this->pi->commands());
    }

    public function testLoginDoesNotRunTheAddressOpenedBefore()
    {
        $user = $this->user(self::ALL);

        $this->get('/admin/poweroff')->assertRedirect('/admin/login');
        $response = $this->post('/admin/login', ['email' => $user->email, 'password' => 'secret-for-tests']);
        $this->get($response->headers->get('Location'))->assertRedirect('/admin/dashboard');

        $this->assertAuthenticatedAs($user, backpack_guard_name());
        $this->assertSame([], $this->pi->commands());
    }

    public function testAjaxCommandReturnsTheNewState()
    {
        $this->loginWith(...self::ALL);
        $data = json_decode($this->post('/admin/zone/play/Zona_1', [], ['X-Requested-With' => 'XMLHttpRequest'])->getContent());

        $this->assertSame(1, $data->zones->Zona_1->state);
        $this->assertCount(1, $data->messages->success);
        $this->assertStringEndsWith('/admin/zone/pause/Zona_1', $data->zones->Zona_1->actionHref);
    }

    public function testDashboardHasNoLinkThatRunsACommand()
    {
        $this->loginWith(...self::ALL);
        $html = $this->get('/admin/dashboard')->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('#href="[^"]*/admin/(reboot|poweroff|zone/all_)#', $html);
        foreach (['reboot', 'poweroff', 'zone/all_stop', 'zone/all_stop/disable_scheduling', 'zone/all_enable_cron'] as $uri) {
            $this->assertMatchesRegularExpression('#<button type="submit" form="pigarden-command"[^>]*formaction="[^"]*/admin/'.$uri.'"#', $html);
        }
        $this->assertStringContainsString('sendPigardenCommand(', $html);
    }

    public function testCookiesAreLaxAndSecureOnlyOverHttps()
    {
        foreach (['http' => false, 'https' => true] as $scheme => $secure) {
            $user = $this->user();
            $response = $this->post("$scheme://localhost/admin/login", ['email' => $user->email, 'password' => 'secret-for-tests', 'remember' => 1]);
            $cookies = $response->headers->getCookies();
            $this->assertCount(3, $cookies); // session, XSRF-TOKEN, remember
            foreach ($cookies as $cookie) {
                $this->assertSame('lax', $cookie->getSameSite(), $cookie->getName());
                $this->assertSame($secure, $cookie->isSecure(), "$scheme ".$cookie->getName());
            }
            auth(backpack_guard_name())->logout();
            $this->flushSession();
        }
    }
}
