<?php

namespace App\Filament\Pages;

use App\Models\Lead;
use App\Models\OutreachSetting;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class OutreachSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationGroup = 'Outreach';

    protected static string $view = 'filament.pages.outreach-settings';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(OutreachSetting::current()->attributesToArray());
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Section::make('Limits')->schema([
                Toggle::make('paused')->label('Pause the routine and all sending'),
                Toggle::make('auto_send')->label('Send emails without my approval'),
                TextInput::make('dm_daily_cap')->label('DM leads a day')->integer()->required()->minValue(0)->maxValue(30),
                TextInput::make('email_daily_cap')->label('Emails a day')->integer()->required()->minValue(0)->maxValue(20),
            ])->columns(2),
            Section::make('Who to look for')->schema([
                CheckboxList::make('targets')
                    ->options(array_combine(Lead::TYPES, array_map('ucfirst', Lead::TYPES)))
                    ->columns(3),
                Repeater::make('places')->schema([
                    TextInput::make('city')->required(),
                    TextInput::make('country')->required()->length(2)->helperText('Two letters, e.g. NG'),
                ])->columns(2),
            ]),
            Section::make('Signature')->schema([
                TextInput::make('sender_name')->required(),
                TextInput::make('portfolio_url')->url()->required(),
                TextInput::make('reply_email')->email(),
                TextInput::make('whatsapp'),
                TextInput::make('postal_address')->helperText('Required before emails can go to the US.')->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public function save(): void
    {
        OutreachSetting::current()->update($this->form->getState());

        Notification::make()->title('Saved')->success()->send();
    }
}
