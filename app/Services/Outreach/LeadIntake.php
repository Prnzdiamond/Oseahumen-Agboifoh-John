<?php

namespace App\Services\Outreach;

use App\Jobs\SendOutreachEmail;
use App\Models\Lead;
use App\Models\OutreachSetting;
use App\Models\Suppression;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The only way a lead gets into the database. Opt-outs are checked first,
 * then duplicates, then the daily limit (a "day" is a Lagos day).
 */
class LeadIntake
{
    public const TIMEZONE = 'Africa/Lagos';

    /**
     * @return array{added: list<Lead>, rejected: list<array{name: string, reason: string}>}
     */
    public function add(array $leads): array
    {
        $settings = OutreachSetting::current();
        $added = [];
        $rejected = [];

        foreach ($leads as $data) {
            $keys = ContactKey::for($data);

            $reason = match (true) {
                Suppression::whereIn('key', $keys)->exists() => 'suppressed',
                DB::table('lead_keys')->whereIn('key', $keys)->exists() => 'duplicate',
                $this->remaining($settings, $data['channel']) < 1 => 'cap',
                default => null,
            };

            if ($reason === null) {
                try {
                    $added[] = $lead = $this->store($data, $keys);
                    $this->autoSend($settings, $lead);

                    continue;
                } catch (UniqueConstraintViolationException) {
                    $reason = 'duplicate';
                }
            }

            $rejected[] = ['name' => $data['name'], 'reason' => $reason];
        }

        return ['added' => $added, 'rejected' => $rejected];
    }

    /** Unconfirmed leads always wait for John, even with auto-send on. */
    private function autoSend(OutreachSetting $settings, Lead $lead): void
    {
        if ($settings->auto_send && $lead->channel === 'email' && $lead->confirmed) {
            $lead->update(['status' => 'approved']);
            SendOutreachEmail::dispatch($lead->id);
        }
    }

    /** How many more leads of this channel's kind (email or DM) fit today. */
    public function remaining(OutreachSetting $settings, string $channel): int
    {
        $email = $channel === 'email';
        $start = now(self::TIMEZONE)->startOfDay()->setTimezone(config('app.timezone'));

        $used = Lead::where('channel', $email ? '=' : '!=', 'email')
            ->where('created_at', '>=', $start)
            ->count();

        return max(0, ($email ? $settings->email_daily_cap : $settings->dm_daily_cap) - $used);
    }

    private function store(array $data, array $keys): Lead
    {
        return DB::transaction(function () use ($data, $keys) {
            $lead = Lead::create(collect($data)->except(['status', 'claimed_at', 'sent_at'])->all());

            DB::table('lead_keys')->insert(
                array_map(fn (string $key) => ['lead_id' => $lead->id, 'key' => $key], array_unique($keys))
            );

            return $lead;
        });
    }
}
