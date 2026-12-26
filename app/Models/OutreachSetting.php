<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The single row of outreach settings, edited in /admin. */
class OutreachSetting extends Model
{
    protected $fillable = [
        'paused', 'dm_daily_cap', 'email_daily_cap', 'auto_send', 'targets', 'places',
        'sender_name', 'portfolio_url', 'reply_email', 'whatsapp', 'postal_address',
        'last_run_at', 'stale_alerted_at',
    ];

    protected function casts(): array
    {
        return [
            'paused' => 'boolean',
            'auto_send' => 'boolean',
            'dm_daily_cap' => 'integer',
            'email_daily_cap' => 'integer',
            'targets' => 'array',
            'places' => 'array',
            'last_run_at' => 'datetime',
            'stale_alerted_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? static::create([
            'paused' => false,
            'dm_daily_cap' => 10,
            'email_daily_cap' => 5,
            'auto_send' => false,
            'targets' => Lead::TYPES,
            'places' => [
                ['city' => 'Lagos', 'country' => 'NG'],
                ['city' => 'Abuja', 'country' => 'NG'],
                ['city' => 'Port Harcourt', 'country' => 'NG'],
                ['city' => 'Benin City', 'country' => 'NG'],
                ['city' => 'Enugu', 'country' => 'NG'],
                ['city' => 'Ibadan', 'country' => 'NG'],
                ['city' => 'Houston', 'country' => 'US'],
                ['city' => 'Atlanta', 'country' => 'US'],
                ['city' => 'Dallas', 'country' => 'US'],
            ],
            'sender_name' => 'Oseahumen John',
            'portfolio_url' => 'https://oseahumen-agboifoh-john.vercel.app',
        ]);
    }
}
