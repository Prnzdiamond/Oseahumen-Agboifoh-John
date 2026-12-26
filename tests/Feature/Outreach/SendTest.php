<?php

namespace Tests\Feature\Outreach;

use App\Jobs\SendOutreachEmail;
use App\Models\Lead;
use App\Models\OutreachSetting;
use App\Models\Suppression;
use App\Services\Outreach\LeadIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class SendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.mailers.outreach' => ['transport' => 'array', 'from' => ['address' => 'john@send.test', 'name' => 'John']]]);
    }

    private function make(array $over = [], string $status = 'approved'): Lead
    {
        $email = fake()->unique()->safeEmail();
        $lead = app(LeadIntake::class)->add([IntakeTest::lead(array_merge(
            ['channel' => 'email', 'handle' => null, 'email' => $email, 'subject' => 'Your site', 'message' => 'Hi & welcome'], $over
        ))])['added'][0];
        $lead->update(['status' => $status]);

        return $lead;
    }

    private function sent()
    {
        return Mail::mailer('outreach')->getSymfonyTransport()->messages();
    }

    private function send(Lead $lead): void
    {
        SendOutreachEmail::dispatchSync($lead->id);
    }

    public function test_running_twice_sends_one_mail(): void
    {
        $lead = $this->make();
        $this->send($lead);
        $this->send($lead);

        $this->assertCount(1, $this->sent());
        $this->assertSame('sent', $lead->fresh()->status);
    }

    public function test_opt_out_after_queueing_is_never_sent(): void
    {
        $lead = $this->make(['email' => 'a@a.com']);
        Suppression::create(['key' => 'email:a@a.com']);
        $this->send($lead);

        $this->assertCount(0, $this->sent());
        $this->assertSame('opted_out', $lead->fresh()->status);
    }

    public function test_daily_cap_holds_until_the_next_lagos_day(): void
    {
        $this->travelTo('2026-12-28 09:00:00');
        $first = $this->make();
        $second = $this->make();
        OutreachSetting::current()->update(['email_daily_cap' => 1]);

        $this->send($first);
        $this->send($second);
        $this->assertSame('approved', $second->fresh()->status);

        $this->travelTo('2026-12-29 09:00:00');
        $this->artisan('outreach:send')->assertSuccessful();
        $this->assertSame('sent', $second->fresh()->status);
        $this->assertCount(2, $this->sent());
    }

    public function test_failure_is_not_retried_automatically(): void
    {
        Mail::shouldReceive('mailer')->once()->andThrow(new RuntimeException('smtp down'));
        $lead = $this->make();

        $this->send($lead);
        $this->artisan('outreach:send');

        $this->assertSame('failed', $lead->fresh()->status);
    }

    public function test_opt_out_headers_link_and_postal_address(): void
    {
        OutreachSetting::current()->update(['postal_address' => '1 Test Road, Benin City', 'reply_email' => 'john@reply.test']);
        $this->send($this->make(['country' => 'US']));

        $mail = $this->sent()->first()->getOriginalMessage();

        $this->assertStringContainsString('/outreach/unsubscribe/', $mail->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
        $this->assertSame('List-Unsubscribe=One-Click', $mail->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
        $this->assertSame('john@reply.test', $mail->getReplyTo()[0]->getAddress());
        $this->assertStringContainsString('Hi & welcome', $mail->getTextBody());
        $this->assertStringContainsString('/outreach/unsubscribe/', $mail->getTextBody());
        $this->assertStringContainsString('1 Test Road, Benin City', $mail->getTextBody());
    }

    public function test_us_lead_waits_for_a_postal_address(): void
    {
        $lead = $this->make(['country' => 'US']);
        $this->send($lead);

        $this->assertCount(0, $this->sent());
        $this->assertSame('approved', $lead->fresh()->status);
    }

    public function test_nothing_is_sent_while_paused_or_without_a_mail_server(): void
    {
        $lead = $this->make();
        OutreachSetting::current()->update(['paused' => true]);
        $this->send($lead);
        OutreachSetting::current()->update(['paused' => false]);
        config(['mail.mailers.outreach' => ['transport' => 'smtp', 'host' => null]]);
        $this->send($lead);

        $this->assertSame('approved', $lead->fresh()->status);
        $this->assertNull($lead->fresh()->claimed_at);
    }

    public function test_auto_send_only_for_confirmed_leads(): void
    {
        OutreachSetting::current()->update(['auto_send' => true]);
        $confirmed = app(LeadIntake::class)->add([IntakeTest::lead(['channel' => 'email', 'handle' => null, 'email' => 'c@c.com', 'subject' => 'Hi'])])['added'][0];
        $unconfirmed = app(LeadIntake::class)->add([IntakeTest::lead(['channel' => 'email', 'handle' => null, 'email' => 'u@u.com', 'subject' => 'Hi', 'confirmed' => false])])['added'][0];

        $this->assertSame('sent', $confirmed->fresh()->status);
        $this->assertSame('new', $unconfirmed->fresh()->status);
    }

    public function test_approving_on_the_page_sends(): void
    {
        $lead = $this->make(status: 'new');
        $this->post($lead->actionUrl(), ['action' => 'approve']);

        $this->assertSame('sent', $lead->fresh()->status);
    }
}
