<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Throwaway key for this test only. Do not commit an APP_KEY.
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->app->forgetInstance('encrypter');
    }
}
