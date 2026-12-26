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
        Lead::where('channel', 'email')
            ->where('status', 'approved')
            ->whereNull('claimed_at')
            ->oldest()
            ->limit(SendOutreachEmail::remainingToday(OutreachSetting::current()))
            ->pluck('id')
            ->each(fn (int $id) => SendOutreachEmail::dispatch($id));

        return self::SUCCESS;
    }
}
