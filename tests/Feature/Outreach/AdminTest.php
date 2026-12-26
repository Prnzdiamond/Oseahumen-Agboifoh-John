<?php

namespace Tests\Feature\Outreach;

use App\Filament\Pages\OutreachSettings;
use App\Filament\Resources\LeadResource\Pages\ListLeads;
use App\Models\Lead;
use App\Models\OutreachSetting;
use App\Models\Suppression;
use App\Models\User;
use App\Services\Outreach\LeadCsv;
use App\Services\Outreach\LeadIntake;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['is_owner' => true]));
    }

    private function make(array $over = []): Lead
    {
        return app(LeadIntake::class)->add([IntakeTest::lead($over)])['added'][0];
    }

    public function test_list_filters_and_marks(): void
    {
        $dm = $this->make();
        $mail = $this->make(['channel' => 'email', 'handle' => null, 'email' => 'a@a.com', 'subject' => 'Hi']);
        $mail->update(['status' => 'sent']);

        Livewire::test(ListLeads::class)
            ->assertCanSeeTableRecords([$dm, $mail])
            ->filterTable('status', 'sent')
            ->assertCanSeeTableRecords([$mail])
            ->assertCanNotSeeTableRecords([$dm])
            ->resetTableFilters()
            ->filterTable('channel', 'instagram')
            ->assertCanNotSeeTableRecords([$mail])
            ->resetTableFilters()
            ->callTableAction('replied', $mail)
            ->callTableAction('optOut', $dm);

        $this->assertSame('replied', $mail->fresh()->status);
        $this->assertSame('opted_out', $dm->fresh()->status);
        $this->assertTrue(Suppression::where('key', 'handle:instagram:adabakes')->exists());
    }

    public function test_csv_neutralises_formulas(): void
    {
        $this->make(['name' => '=HYPERLINK("x")']);
        $this->make(['handle' => 'bola', 'name' => 'Bola']);

        $rows = array_map(
            fn ($line) => str_getcsv($line, escape: ''),
            explode("\n", trim(LeadCsv::build(Lead::orderBy('id')->get())))
        );

        $this->assertCount(3, $rows);
        $this->assertSame('\'=HYPERLINK("x")', $rows[1][0]);
        Livewire::test(ListLeads::class)->callAction('export')->assertFileDownloaded('leads.csv');
    }

    public function test_settings_reject_limits_above_the_maximum(): void
    {
        Livewire::test(OutreachSettings::class)
            ->fillForm(['dm_daily_cap' => 31, 'email_daily_cap' => 21])
            ->call('save')
            ->assertHasFormErrors(['dm_daily_cap', 'email_daily_cap']);

        Livewire::test(OutreachSettings::class)
            ->fillForm(['dm_daily_cap' => 30, 'whatsapp' => '+2348000000000'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(30, OutreachSetting::current()->dm_daily_cap);
        $this->assertSame('+2348000000000', OutreachSetting::current()->whatsapp);
    }
}
