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
        foreach (DB::table('lead_keys')->where('lead_id', $this->id)->pluck('key') as $key) {
            Suppression::firstOrCreate(['key' => $key], ['reason' => $reason]);
        }

        $this->update(['status' => 'opted_out']);
    }
}
