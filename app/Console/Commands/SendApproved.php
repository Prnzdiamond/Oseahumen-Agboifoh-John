<?php

namespace App\Console\Commands;

use App\Jobs\SendOutreachEmail;
use App\Models\Lead;
use App\Models\OutreachSetting;
use Illuminate\Console\Command;

/** Picks up approved emails held back by a limit, a pause or missing setup. */
class SendApproved extends Command
{
    protected $signature = 'outreach:send';

    protected $description = 'Queue approved outreach emails that have not been sent';

    public function handle(): int
    {
        $settings = OutreachSetting::current();

        Lead::where('channel', 'email')
            ->where('status', 'approved')
            ->whereNull('claimed_at')
            // Held for want of a postal address; they must not crowd out the rest.
            ->when(blank($settings->postal_address), fn ($q) => $q->whereNotIn('country', ['US', 'CA']))
            ->oldest()
            ->limit(SendOutreachEmail::remainingToday($settings))
            ->pluck('id')
            ->each(fn (int $id) => SendOutreachEmail::dispatch($id));

        return self::SUCCESS;
    }
}
