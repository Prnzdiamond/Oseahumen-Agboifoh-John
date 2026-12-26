<?php

namespace Tests\Feature\Outreach;

use App\Models\Lead;
use App\Models\OutreachSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.outreach.token' => 'secret-token']);
    }

    private function post_leads(array ...$leads)
    {
        return $this->withToken('secret-token')->postJson('/api/outreach/leads', ['leads' => $leads]);
    }

    public function test_token_is_required(): void
    {
        $this->getJson('/api/outreach/brief')->assertUnauthorized();
        $this->withToken('wrong')->getJson('/api/outreach/brief')->assertUnauthorized();

        config(['services.outreach.token' => '']);
        $this->withToken('')->getJson('/api/outreach/brief')->assertUnauthorized();
    }

    public function test_no_origin_header_is_needed(): void
    {
        $this->withToken('secret-token')->getJson('/api/outreach/brief')
            ->assertOk()
            ->assertJsonPath('want_dm', 10)
            ->assertJsonPath('want_email', 5)
            ->assertJsonPath('sender.name', 'Oseahumen John');
    }

    public function test_leads_are_added_and_the_run_recorded(): void
    {
        $this->post_leads(IntakeTest::lead(), IntakeTest::lead())
            ->assertOk()
            ->assertJsonPath('added', 1)
            ->assertJsonPath('rejected.0.reason', 'duplicate');

        $this->assertNotNull(OutreachSetting::current()->last_run_at);
    }

    public function test_bad_links_and_long_messages_are_refused(): void
    {
        $this->post_leads(IntakeTest::lead(['evidence_url' => 'javascript:alert(1)']))->assertUnprocessable();
        $this->post_leads(IntakeTest::lead(['website' => 'javascript:alert(1)']))->assertUnprocessable();
        $this->post_leads(IntakeTest::lead(['message' => str_repeat('word ', 90)]))->assertUnprocessable();
        $this->post_leads(IntakeTest::lead(['channel' => 'whatsapp', 'phone' => null]))->assertUnprocessable();

        $this->assertSame(0, Lead::count());
    }

    public function test_paused_stops_the_routine(): void
    {
        OutreachSetting::current()->update(['paused' => true]);

        $this->withToken('secret-token')->getJson('/api/outreach/brief')->assertJsonPath('want_dm', 0);
        $this->post_leads(IntakeTest::lead())->assertConflict();
    }

    public function test_brief_never_exposes_contacts(): void
    {
        $this->post_leads(IntakeTest::lead(['phone' => '08031234567', 'email' => 'ada@adabakes.ng', 'website' => 'https://adabakes.ng']));

        $response = $this->withToken('secret-token')->getJson('/api/outreach/brief');

        $this->assertStringNotContainsString('8031234567', $response->getContent());
        $this->assertStringNotContainsString('ada@', $response->getContent());
        $response->assertJsonPath('skip.domains', ['adabakes.ng']);
        $this->assertContains(hash('sha256', 'phone:+2348031234567'), $response->json('skip.key_hashes'));
    }
}
