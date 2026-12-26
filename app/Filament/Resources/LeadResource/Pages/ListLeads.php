<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Resources\LeadResource;
use App\Models\Lead;
use App\Services\Outreach\LeadCsv;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListLeads extends ListRecords
{
    protected static string $resource = LeadResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export CSV')
                ->action(fn () => response()->streamDownload(
                    fn () => print (LeadCsv::build(Lead::latest()->get())),
                    'leads.csv'
                )),
        ];
    }
}
