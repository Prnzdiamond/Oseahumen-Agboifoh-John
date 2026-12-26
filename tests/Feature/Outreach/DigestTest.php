<?php

namespace Tests\Feature\Outreach;

use App\Mail\LeadDigest;
use App\Mail\RoutineStale;
use App\Models\OutreachSetting;
use App\Services\Outreach\LeadIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DigestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.outreach.token' => 't', 'services.outreach.notify_email' => 'me@example.com']);
        Mail::fake();
    }

    private function post_leads(array ...$leads): void
    {
        $this->withToken('t')->postJson('/api/outreach/leads', ['leads' => $leads])->assertOk();
    }

    public function test_one_digest_per_run_that_adds_leads(): void
    {
        $this->post_leads(IntakeTest::lead(), IntakeTest::lead(['handle' => 'bola']));
        Mail::assertQueued(LeadDigest::class, 1);
        Mail::assertQueued(LeadDigest::class, fn ($mail) => $mail->hasTo('me@example.com') && $mail->leads->count() === 2);

        $this->post_leads(IntakeTest::lead());
        Mail::assertQueued(LeadDigest::class, 1);
    }

    public function test_digest_shows_problem_flag_and_buttons(): void
    {
        $leads = app(LeadIntake::class)->add([
            IntakeTest::lead(['confirmed' => false]),
            IntakeTest::lead(['name' => 'Bola', 'channel' => 'whatsapp', 'handle' => null, 'phone' => '08031234567']),
        ])['added'];

        $mail = new LeadDigest(collect($leads));

        $mail->assertHasSubject('2 new leads to message');
        $mail->assertSeeInHtml('Ada Bakes');
        $mail->assertSeeInHtml('No website');
        $mail->assertSeeInHtml('unconfirmed');
        $mail->assertSeeInHtml('https://wa.me/2348031234567', false);
        $mail->assertSeeInHtml("/outreach/leads/{$leads[0]->id}?", false);
        $mail->assertSeeInHtml("/outreach/leads/{$leads[1]->id}?", false);
    }

    public function test_stale_routine_alerts_once(): void
    {
        OutreachSetting::current()->update(['last_run_at' => now()->subHours(13)]);
        $this->artisan('outreach:check')->assertSuccessful();
        Mail::assertNothingQueued();

        $this->travel(2)->hours();
        $this->artisan('outreach:check');
        $this->artisan('outreach:check');
        Mail::assertQueued(RoutineStale::class, 1);
    }

    public function test_no_alert_while_paused(): void
    {
        OutreachSetting::current()->update(['last_run_at' => now()->subDay(), 'paused' => true]);
        $this->artisan('outreach:check');

        Mail::assertNothingQueued();
    }
}
