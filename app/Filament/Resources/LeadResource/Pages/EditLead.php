<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Resources\LeadResource;
use App\Services\Outreach\ContactKey;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EditLead extends EditRecord
{
    protected static string $resource = LeadResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $keys = ContactKey::for(array_merge($this->getRecord()->attributesToArray(), $data));

        if (DB::table('lead_keys')->whereIn('key', $keys)->where('lead_id', '!=', $this->getRecord()->getKey())->exists()) {
            throw ValidationException::withMessages(['data.email' => 'Another lead already has one of these contacts.']);
        }

        return $data;
    }
}
