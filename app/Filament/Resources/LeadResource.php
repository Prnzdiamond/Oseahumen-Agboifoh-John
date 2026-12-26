<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeadResource\Pages;
use App\Models\Lead;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Leads are added only by the routine. Erasing one opts it out first, so the
 * same person is not found and messaged again.
 */
class LeadResource extends Resource
{
    protected static ?string $model = Lead::class;

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationGroup = 'Outreach';

    public static function canCreate(): bool
    {
        return false;
    }

    private static function options(array $values): array
    {
        return array_combine($values, array_map(fn ($v) => ucfirst(str_replace('_', ' ', $v)), $values));
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->required(),
            Select::make('status')->options(self::options(Lead::STATUSES))->required(),
            TextInput::make('email')->email(),
            TextInput::make('phone'),
            TextInput::make('handle'),
            TextInput::make('website')->url(),
            Textarea::make('problem')->required()->columnSpanFull(),
            TextInput::make('subject')->columnSpanFull(),
            Textarea::make('message')->required()->rows(8)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->weight('semibold'),
                TextColumn::make('city')->toggleable(),
                TextColumn::make('country'),
                TextColumn::make('channel')->badge(),
                TextColumn::make('status')->badge(),
                IconColumn::make('confirmed')->boolean(),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(self::options(Lead::STATUSES)),
                SelectFilter::make('channel')->options(self::options(Lead::CHANNELS)),
            ])
            ->actions([
                Tables\Actions\Action::make('open')
                    ->url(fn (Lead $record) => $record->actionUrl(), shouldOpenInNewTab: true),
                Tables\Actions\Action::make('replied')
                    ->label('Mark replied')
                    ->visible(fn (Lead $record) => $record->status !== 'opted_out')
                    ->action(fn (Lead $record) => $record->update(['status' => 'replied'])),
                Tables\Actions\Action::make('optOut')
                    ->label('Opt out')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(fn (Lead $record) => $record->optOut('marked in admin')),
                Tables\Actions\EditAction::make(),
                // Erasing on request still has to remember not to contact them.
                Tables\Actions\DeleteAction::make()
                    ->label('Erase')
                    ->before(fn (Lead $record) => $record->optOut('erased')),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLeads::route('/'),
            'edit' => Pages\EditLead::route('/{record}/edit'),
        ];
    }
}
