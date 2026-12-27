<?php

namespace Tests;

use App\Models\BackpackUser;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;

/**
 * Requests to the whole panel, with a database in memory and a fake piGarden.
 */
abstract class PanelTestCase extends TestCase
{
    use RefreshDatabase;

    /** @var FakePiGarden */
    protected $pi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionsSeeder::class);
        $this->pi = new FakePiGarden();
    }

    protected function tearDown(): void
    {
        $this->pi->stop();
        parent::tearDown();
    }

    protected function user(array $permissions = []): BackpackUser
    {
        $user = new BackpackUser();
        $user->name = 'Test';
        $user->email = uniqid().'@example.test';
        $user->password = bcrypt('secret-for-tests');
        $user->save();
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::findByName($permission, backpack_guard_name()));
        }

        return $user;
    }

    protected function loginWith(...$permissions): BackpackUser
    {
        $user = $this->user($permissions);
        $this->actingAs($user, backpack_guard_name());

        return $user;
    }

    /**
     * Laravel skips the CSRF check while running tests: use it for real.
     */
    protected function enforceCsrf()
    {
        $this->app->bind(\App\Http\Middleware\VerifyCsrfToken::class, function ($app) {
            return new class($app, $app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
                protected function runningUnitTests()
                {
                    return false;
                }
            };
        });
    }

    /** Every request is a new php process in production */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        \App\PiGardenSocketClient::forgetRequestState();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
