<?php

namespace App\Jobs;

use App\Mail\OutreachEmail;
use App\Models\Lead;
use App\Models\OutreachSetting;
use App\Models\Suppression;
use App\Services\Outreach\LeadIntake;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * THE only place an email is sent to a lead. Every rule is checked again here,
 * at send time, because things change while a lead waits in the queue.
 */
class SendOutreachEmail implements ShouldQueue
{
    use Queueable;

    /** A retry could email someone twice; a failure waits for John instead. */
    public int $tries = 1;

    public function __construct(public int $leadId) {}

    public function handle(): void
    {
        $lead = Lead::find($this->leadId);

        if (! $lead || $lead->channel !== 'email' || $lead->status !== 'approved') {
            return;
        }

        $keys = DB::table('lead_keys')->where('lead_id', $lead->id)->pluck('key');

        if (Suppression::whereIn('key', $keys)->exists()) {
            $lead->update(['status' => 'opted_out']);

            return;
        }

        $settings = OutreachSetting::current();

        // In all these cases the lead stays approved and is picked up later.
        if ($settings->paused
            || ! self::mailerReady()
            || (in_array($lead->country, ['US', 'CA'], true) && blank($settings->postal_address))
            || self::remainingToday($settings) < 1) {
            return;
        }

        // Claim the lead in one statement so two workers cannot both send.
        $claimed = Lead::whereKey($lead->id)
            ->where('status', 'approved')
            ->whereNull('claimed_at')
            ->update(['claimed_at' => now()]);

        if (! $claimed) {
            return;
        }

        try {
            Mail::mailer('outreach')->to($lead->email)->send(new OutreachEmail($lead, $settings));
        } catch (Throwable $e) {
            report($e);
            $lead->update(['status' => 'failed']);

            return;
        }

        $lead->update(['status' => 'sent', 'sent_at' => now()]);
    }

    /** Sending stays off until a sending domain's mail server is configured. */
    public static function mailerReady(): bool
    {
        $mailer = (array) config('mail.mailers.outreach');

        return ($mailer['transport'] ?? null) !== 'smtp' || filled($mailer['host'] ?? null);
    }

    public static function remainingToday(OutreachSetting $settings): int
    {
        $start = now(LeadIntake::TIMEZONE)->startOfDay()->setTimezone(config('app.timezone'));

        return max(0, $settings->email_daily_cap - Lead::where('claimed_at', '>=', $start)->count());
    }
}
