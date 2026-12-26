<?php

namespace Tests\Feature\Outreach;

use App\Models\Lead;
use App\Models\OutreachSetting;
use App\Models\Suppression;
use App\Services\Outreach\ContactKey;
use App\Services\Outreach\LeadIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IntakeTest extends TestCase
{
    use RefreshDatabase;

    public static function lead(array $over = []): array
    {
        return array_merge([
            'name' => 'Ada Bakes', 'type' => 'business', 'country' => 'NG', 'city' => 'Enugu',
            'channel' => 'instagram', 'handle' => 'adabakes', 'email' => null, 'phone' => null, 'website' => null,
            'problem' => 'No website', 'evidence_url' => 'https://www.instagram.com/adabakes/',
            'checks' => ['bio'], 'confirmed' => true, 'subject' => null, 'message' => 'Hi Ada.',
        ], $over);
    }

    private function add(array ...$leads): array
    {
        return app(LeadIntake::class)->add($leads);
    }

    public function test_local_and_international_phone_match(): void
    {
        $local = ContactKey::for(['phone' => '0803 123 4567', 'country' => 'NG']);
        $intl = ContactKey::for(['phone' => '+2348031234567', 'country' => 'NG']);

        $this->assertSame(['phone:+2348031234567'], $local);
        $this->assertSame($local, $intl);
    }

    public function test_any_shared_key_is_a_duplicate(): void
    {
        $this->add(self::lead(['phone' => '08031234567']));
        Lead::query()->update(['status' => 'skipped']);

        $result = $this->add(self::lead(['name' => 'Other', 'channel' => 'whatsapp', 'handle' => null, 'phone' => '+234 803 123 4567']));

        $this->assertSame([['name' => 'Other', 'reason' => 'duplicate']], $result['rejected']);
        $this->assertSame(1, Lead::count());
    }

    public function test_suppressed_contact_is_rejected(): void
    {
        Suppression::create(['key' => 'handle:instagram:adabakes', 'reason' => 'asked']);

        $result = $this->add(self::lead(['handle' => '@AdaBakes']));

        $this->assertSame('suppressed', $result['rejected'][0]['reason']);
        $this->assertSame(0, Lead::count());
    }

    public function test_social_links_are_not_domains(): void
    {
        $result = $this->add(
            self::lead(['website' => 'https://instagram.com/adabakes']),
            self::lead(['handle' => 'bola', 'website' => 'https://instagram.com/bola']),
        );

        $this->assertCount(2, $result['added']);
    }

    public function test_dm_cap_counts_lagos_day(): void
    {
        OutreachSetting::current()->update(['dm_daily_cap' => 10, 'email_daily_cap' => 1]);
        $this->travelTo('2026-12-26 22:00:00'); // 23:00 in Lagos

        $leads = array_map(fn ($i) => self::lead(['handle' => "shop$i"]), range(1, 11));
        $result = $this->add(...$leads);

        $this->assertCount(10, $result['added']);
        $this->assertSame('cap', $result['rejected'][0]['reason']);

        $mail = $this->add(
            self::lead(['channel' => 'email', 'handle' => null, 'email' => 'a@a.com']),
            self::lead(['channel' => 'email', 'handle' => null, 'email' => 'b@b.com']),
        );
        $this->assertCount(1, $mail['added']);

        $this->travelTo('2026-12-26 23:30:00'); // 00:30 next day in Lagos
        $this->assertCount(1, $this->add(self::lead(['handle' => 'shop11']))['added']);
    }
}
