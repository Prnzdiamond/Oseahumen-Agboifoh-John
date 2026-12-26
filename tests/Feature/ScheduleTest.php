<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    public function test_nightly_syncs_are_scheduled(): void
    {
        $this->artisan('schedule:list');

        $commands = collect(app(Schedule::class)->events())->pluck('command')->implode("\n");

        $this->assertStringContainsString('technologies:sync', $commands);
        $this->assertStringContainsString('icons:sync', $commands);
    }
}
