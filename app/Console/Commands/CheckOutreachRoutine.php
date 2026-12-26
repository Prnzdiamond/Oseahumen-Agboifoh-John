<?php

namespace App\Console\Commands;

use App\Mail\RoutineStale;
use App\Models\OutreachSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** A routine that silently stops would look like "no leads today". */
class CheckOutreachRoutine extends Command
{
    protected $signature = 'outreach:check';

    protected $description = 'Alert when the outreach routine has not run for 14 hours';

    public function handle(): int
    {
        $settings = OutreachSetting::current();
        $to = config('services.outreach.notify_email');

        $stale = ! $settings->paused
            && $settings->stale_alerted_at === null
            && $settings->last_run_at?->lt(now()->subHours(14));

        if ($stale && $to) {
            Mail::to($to)->queue(new RoutineStale($settings->last_run_at->toDateTimeString()));
            $settings->update(['stale_alerted_at' => now()]);
        }

        return self::SUCCESS;
    }
}
