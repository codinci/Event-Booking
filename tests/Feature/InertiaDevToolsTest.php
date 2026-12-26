<?php

namespace Tests\Feature;

use Inertia\DevTools\DevTools;
use Tests\TestCase;

class InertiaDevToolsTest extends TestCase
{
    public function test_recording_is_opt_in_locally_and_still_redacts_secrets(): void
    {
        $this->app->detectEnvironment(fn () => 'local');

        $this->assertFalse(DevTools::enabled());
        $this->assertContains('password', config()->array('inertia.devtools.redact.keys'));
    }
}
