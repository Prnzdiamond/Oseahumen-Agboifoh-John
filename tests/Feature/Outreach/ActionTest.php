<?php

namespace Tests\Feature\Outreach;

use App\Models\Lead;
use App\Models\Suppression;
use App\Services\Outreach\LeadIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActionTest extends TestCase
{
    use RefreshDatabase;

    private function make(array $over = []): Lead
    {
        return app(LeadIntake::class)->add([IntakeTest::lead($over)])['added'][0];
    }

    public function test_link_must_be_signed_and_unexpired(): void
    {
        $lead = $this->make();
        $url = $lead->actionUrl();

        $this->get("/outreach/leads/{$lead->id}")->assertForbidden();
        $this->get($url)->assertOk();
        $this->travel(8)->days();
        $this->get($url)->assertForbidden();
    }

    public function test_opening_a_link_changes_nothing(): void
    {
        $lead = $this->make();
        $before = $lead->fresh()->toArray();

        $this->get($lead->actionUrl().'&action=sent')->assertForbidden();
        $this->get($lead->actionUrl())->assertOk();
        $this->get($lead->unsubscribeUrl())->assertOk();

        $this->assertSame($before, $lead->fresh()->toArray());
        $this->assertSame(0, Suppression::count());
    }

    public function test_sent_and_skip_set_the_status(): void
    {
        $lead = $this->make();
        $this->post($lead->actionUrl(), ['action' => 'sent', 'message' => 'Edited.'])->assertRedirect();
        $this->assertSame('sent', $lead->fresh()->status);
        $this->assertNotNull($lead->fresh()->sent_at);

        $this->post($lead->actionUrl(), ['action' => 'skip'])->assertRedirect();
        $this->assertSame('sent', $lead->fresh()->status, 'a sent lead cannot be skipped');

        $other = $this->make(['handle' => 'bola']);
        $this->post($other->actionUrl(), ['action' => 'skip']);
        $this->assertSame('skipped', $other->fresh()->status);
    }

    public function test_only_email_leads_can_be_approved(): void
    {
        $dm = $this->make();
        $mail = $this->make(['channel' => 'email', 'handle' => null, 'email' => 'a@a.com', 'subject' => 'Hi']);

        $this->post($dm->actionUrl(), ['action' => 'approve']);
        $this->post($mail->actionUrl(), ['action' => 'approve', 'subject' => 'Hello', 'message' => 'New text']);

        $this->assertSame('new', $dm->fresh()->status);
        $this->assertSame(['approved', 'Hello', 'New text'], [$mail->fresh()->status, $mail->fresh()->subject, $mail->fresh()->message]);
    }

    public function test_chat_links(): void
    {
        $wa = $this->make(['channel' => 'whatsapp', 'handle' => null, 'phone' => '08031234567', 'message' => 'Hi Ada & co']);

        $this->assertSame('https://wa.me/2348031234567?text=Hi%20Ada%20%26%20co', $wa->chatUrl());
        $this->assertSame('https://www.instagram.com/adabakes/', $this->make(['handle' => '@AdaBakes'])->chatUrl());
        $this->assertSame('https://www.tiktok.com/@bola', $this->make(['channel' => 'tiktok', 'handle' => 'bola'])->chatUrl());
    }

    public function test_scraped_text_is_escaped(): void
    {
        $lead = $this->make(['message' => '<script>alert(1)</script>', 'name' => '<b>x</b>']);

        $this->get($lead->actionUrl())
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<b>x</b>', false);
    }

    public function test_unsubscribe_suppresses_every_contact(): void
    {
        $lead = $this->make(['channel' => 'email', 'email' => 'a@a.com', 'subject' => 'Hi']);

        $this->post($lead->unsubscribeUrl())->assertOk();

        $this->assertSame('opted_out', $lead->fresh()->status);
        $this->assertSame(
            ['email:a@a.com', 'handle:instagram:adabakes', 'handle:tiktok:adabakes', 'handle:x:adabakes'],
            Suppression::orderBy('key')->pluck('key')->all()
        );
    }
}
