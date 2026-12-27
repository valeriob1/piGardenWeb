<?php

namespace Tests\Feature;

use App\Models\Log;
use Tests\PanelTestCase;

class PanelSettingsTest extends PanelTestCase
{
    public function testLogsCannotBeDeletedFromThePanel()
    {
        $this->loginWith();
        $log = Log::create(['type' => 't', 'level' => 'info', 'datetime_log' => '2026-01-01 00:00:00', 'message' => 'm', 'username' => 'u', 'client_ip' => '127.0.0.1']);

        $this->get('/admin/log')->assertOk();
        $this->assertGreaterThanOrEqual(400, $this->delete("/admin/log/$log->id")->getStatusCode());
        $this->assertDatabaseHas('logs', ['id' => $log->id]);
    }

    public function testApiTokenIsNotSerialized()
    {
        $user = $this->user();
        $user->api_token = 'secret-token';
        $this->assertArrayNotHasKey('api_token', $user->toArray());
        $this->assertSame('secret-token', $user->api_token);
    }

    public function testDockerExpiresTheRoutineLogs()
    {
        $this->assertMatchesRegularExpression(
            '/^\s+PIGARDEN_ROUTINE_LOG_DAYS: "\$\{PIGARDEN_ROUTINE_LOG_DAYS:-[1-9]\d*\}"/m',
            file_get_contents(base_path('docker-compose.yml'))
        );
    }

    public function testPasswordRecoveryNeedsAMailServer()
    {
        $this->assertSame((bool) env('MAIL_HOST'), config('backpack.base.setup_password_recovery_routes'));
        $this->assertFalse(\Route::has('backpack.auth.password.email'));
        $this->post('/admin/password/email', ['email' => 'a@example.test'])->assertNotFound();
        $this->get('/admin/login')->assertOk()->assertDontSee('password/reset');
    }

    public function testFileManagerLinkFollowsThePermission()
    {
        $this->loginWith();
        $this->get('/admin/dashboard')->assertDontSee('/admin/elfinder');
        $this->loginWith('manage setup');
        $this->get('/admin/dashboard')->assertSee('/admin/elfinder');
    }
}
