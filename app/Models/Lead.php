<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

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
}
