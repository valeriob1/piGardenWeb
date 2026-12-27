<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        // In production every request starts from a clean state
        \App\PiGardenSocketClient::forgetRequestState();
        config(['pigarden.schedule_retry_delay' => 0]);
    }
}
