<?php

namespace Tests\Feature\Outreach;

use App\Filament\Resources\LeadResource\Pages\EditLead;
use App\Filament\Resources\LeadResource\Pages\ListLeads;
use App\Models\Lead;
use App\Models\OutreachSetting;
use App\Models\Suppression;
use App\Models\User;
use App\Services\Outreach\ContactKey;
use App\Services\Outreach\LeadIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class ReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.outreach.token' => 't',
            'mail.mailers.outreach' => ['transport' => 'array', 'from' => ['address' => 'john@send.test', 'name' => 'John']],
        ]);
    }

    private function make(array $over = []): Lead
    {
        return app(LeadIntake::class)->add([IntakeTest::lead($over)])['added'][0];
    }

    private function mailLead(array $over = []): Lead
    {
        return $this->make(array_merge(['channel' => 'email', 'handle' => null, 'email' => 'a@a.com', 'subject' => 'Hi'], $over));
    }

    private function sentCount(): int
    {
        return Mail::mailer('outreach')->getSymfonyTransport()->messages()->count();
    }

    private function admin(): void
    {
        $this->actingAs(User::factory()->create(['is_owner' => true]));
    }

    public function test_approve_during_a_send_does_not_send_twice(): void
    {
        $lead = $this->mailLead();
        $url = $lead->actionUrl();
        $tapped = false;

        Event::listen(MessageSending::class, function () use ($url, &$tapped) {
            if (! $tapped) {
                $tapped = true;
                $this->post($url, ['action' => 'approve']);
            }
        });

        $this->post($url, ['action' => 'approve']);

        $this->assertSame(1, $this->sentCount());
        $this->assertNotNull($lead->fresh()->claimed_at);
    }

    public function test_edited_address_is_checked_against_opt_outs(): void
    {
        $this->admin();
        $lead = $this->mailLead();
        Suppression::create(['key' => 'email:no@thanks.com']);

        Livewire::test(EditLead::class, ['record' => $lead->id])
            ->fillForm(['email' => 'no@thanks.com'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->post($lead->actionUrl(), ['action' => 'approve']);

        $this->assertSame(0, $this->sentCount());
        $this->assertSame('opted_out', $lead->fresh()->status);
    }

    public function test_choosing_opted_out_in_admin_suppresses(): void
    {
        $this->admin();
        $lead = $this->mailLead();

        Livewire::test(EditLead::class, ['record' => $lead->id])->fillForm(['status' => 'opted_out'])->call('save');

        $this->assertTrue(Suppression::where('key', 'email:a@a.com')->exists());
    }

    public function test_edit_cannot_take_another_leads_contact(): void
    {
        $this->admin();
        $this->mailLead(['email' => 'first@a.com']);
        $second = $this->mailLead(['email' => 'second@a.com']);

        Livewire::test(EditLead::class, ['record' => $second->id])
            ->fillForm(['email' => 'first@a.com'])
            ->call('save')
            ->assertHasFormErrors(['email']);
    }

    public function test_erasing_a_lead_keeps_it_from_returning(): void
    {
        $this->admin();
        $lead = $this->make();

        Livewire::test(ListLeads::class)->callTableAction('delete', $lead);

        $this->assertSame(0, Lead::count());
        $this->assertSame('suppressed', app(LeadIntake::class)->add([IntakeTest::lead()])['rejected'][0]['reason']);
    }

    public function test_reading_the_brief_counts_as_a_run(): void
    {
        OutreachSetting::current()->update(['last_run_at' => now()->subDay()]);

        $this->withToken('t')->getJson('/api/outreach/brief')->assertOk();

        $this->assertTrue(OutreachSetting::current()->last_run_at->gt(now()->subMinute()));
        $this->withToken('t')->postJson('/api/outreach/leads', ['leads' => []])->assertOk();
    }

    public function test_errors_are_json_and_one_bad_lead_spares_the_rest(): void
    {
        $this->withToken('t')->post('/api/outreach/leads', [], ['Accept' => '*/*'])->assertUnprocessable();

        $this->withToken('t')->postJson('/api/outreach/leads', ['leads' => [
            IntakeTest::lead(['name' => 'Bad', 'handle' => 'bad', 'evidence_url' => 'javascript:alert(1)']),
            IntakeTest::lead(),
        ]])->assertOk()->assertJsonPath('added', 1)->assertJsonPath('rejected.0.name', 'Bad');
    }

    public function test_phone_formats(): void
    {
        $this->assertSame('+2348031234567', ContactKey::phone('+234 (0)803 123 4567', 'NG'));
        $this->assertSame('+2348031234567', ContactKey::phone('0803 123 4567 / 0805 222 3333', 'NG'));
        $this->assertSame('+254712345678', ContactKey::phone('0712 345 678', 'KE'));
        $this->assertSame('+447911123456', ContactKey::phone('07911 123456', 'UK'));
        $this->assertNull(ContactKey::phone('0712 345 678', 'ZZ'));
        $this->assertNull(ContactKey::phone('1234567890123456789', 'NG'));
    }

    public function test_social_profiles_match_across_fields(): void
    {
        $wa = fn (array $over) => IntakeTest::lead(array_merge(['channel' => 'whatsapp', 'handle' => null, 'phone' => '08031234567'], $over));
        $intake = app(LeadIntake::class);

        $intake->add([$wa(['handle' => 'https://www.tiktok.com/@ada'])]);
        $this->assertSame('duplicate', $intake->add([IntakeTest::lead(['channel' => 'tiktok', 'handle' => 'ada'])])['rejected'][0]['reason']);

        $intake->add([$wa(['phone' => '08030000000', 'website' => 'https://instagram.com/zed'])]);
        $this->assertSame('duplicate', $intake->add([IntakeTest::lead(['handle' => 'zed'])])['rejected'][0]['reason']);

        $this->assertSame(['handle:x:ada'], ContactKey::for(['website' => 'https://x.com/ada/status/123']));
        $this->assertSame([], ContactKey::for(['handle' => 'https://instagram.com/p/abc']));
        $this->assertSame([], ContactKey::for(['website' => 'https://m.facebook.com/somebiz']));
    }

    public function test_held_us_emails_do_not_block_others(): void
    {
        OutreachSetting::current()->update(['email_daily_cap' => 2]);
        foreach (['u1@a.com', 'u2@a.com'] as $email) {
            $this->mailLead(['email' => $email, 'country' => 'US'])->update(['status' => 'approved']);
        }
        OutreachSetting::current()->update(['email_daily_cap' => 5]);
        $ng = $this->mailLead(['email' => 'ng@a.com']);
        $ng->update(['status' => 'approved']);
        OutreachSetting::current()->update(['email_daily_cap' => 2]);

        $this->artisan('outreach:send');

        $this->assertSame('sent', $ng->fresh()->status);
    }
}
