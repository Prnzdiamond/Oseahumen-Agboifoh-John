<?php

namespace App\Models;

use App\Services\Outreach\ContactKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class Lead extends Model
{
    public const CHANNELS = ['email', 'whatsapp', 'instagram', 'tiktok', 'x'];

    public const TYPES = ['business', 'individual', 'church', 'school', 'ngo', 'event'];

    public const STATUSES = ['new', 'approved', 'sent', 'replied', 'won', 'skipped', 'opted_out', 'failed'];

    protected $fillable = [
        'name', 'type', 'country', 'city', 'channel', 'email', 'phone', 'handle', 'website',
        'problem', 'evidence_url', 'checks', 'confirmed', 'subject', 'message',
        'status', 'claimed_at', 'sent_at',
    ];

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return [
            'checks' => 'array',
            'confirmed' => 'boolean',
            'claimed_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    private const CONTACT_FIELDS = ['email', 'phone', 'handle', 'website', 'channel', 'country'];

    /** Keeps duplicate checks and opt-outs true when a lead is edited by hand. */
    protected static function booted(): void
    {
        static::updated(function (Lead $lead) {
            // Keys are only ever added: an old contact is never forgotten.
            if ($lead->wasChanged(self::CONTACT_FIELDS)) {
                DB::table('lead_keys')->insertOrIgnore(array_map(
                    fn (string $key) => ['lead_id' => $lead->id, 'key' => $key],
                    ContactKey::for($lead->attributesToArray())
                ));
            }

            if ($lead->wasChanged('status') && $lead->status === 'opted_out') {
                $lead->suppress('opted out');
            }
        });
    }

    /** Every key this lead has ever had, plus those of its current details. */
    public function allKeys(): array
    {
        return DB::table('lead_keys')->where('lead_id', $this->id)->pluck('key')
            ->merge(ContactKey::for($this->attributesToArray()))
            ->unique()->values()->all();
    }

    private function suppress(string $reason): void
    {
        foreach ($this->allKeys() as $key) {
            Suppression::firstOrCreate(['key' => $key], ['reason' => $reason]);
        }
    }

    /** Statuses in which a lead may still be edited, approved, sent or skipped. */
    public function isOpen(): bool
    {
        return in_array($this->status, ['new', 'approved', 'failed'], true);
    }

    /** The button in the digest. Expires, and opening it changes nothing. */
    public function actionUrl(): string
    {
        return URL::temporarySignedRoute('outreach.lead', now()->addDays(7), ['lead' => $this->id]);
    }

    /** Never expires: an opt-out link must keep working. */
    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('outreach.unsubscribe', ['lead' => $this->id]);
    }

    /** Where John goes to send a DM; null for email leads. */
    public function chatUrl(): ?string
    {
        if ($this->channel === 'email') {
            return null;
        }

        if ($this->channel === 'whatsapp') {
            $number = ltrim((string) ContactKey::phone($this->phone, $this->country), '+');

            return "https://wa.me/$number?text=".rawurlencode($this->message);
        }

        $handle = rawurlencode((string) ContactKey::handle($this->handle));

        return match ($this->channel) {
            'tiktok' => "https://www.tiktok.com/@$handle",
            'x' => "https://x.com/$handle",
            default => "https://www.instagram.com/$handle/",
        };
    }

    /** Blocks every known way of reaching this lead, permanently. */
    public function optOut(string $reason): void
    {
        $this->suppress($reason);
        $this->update(['status' => 'opted_out']);
    }
}
