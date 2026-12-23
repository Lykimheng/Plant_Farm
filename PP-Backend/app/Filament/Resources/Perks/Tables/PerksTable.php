<?php

namespace App\Filament\Resources\Perks\Tables;

use App\Filament\Resources\Perks\Schemas\PerkForm;
use App\Models\Perk;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class PerksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')
                    ->description(fn (Perk $record) => $record->subtitle)
                    ->searchable(['title', 'subtitle'])
                    ->wrap(),

                TextColumn::make('title_km')
                    ->label('Khmer')
                    ->description(fn (Perk $record) => $record->subtitle_km)
                    ->placeholder('Not translated')
                    ->wrap(),

                TextColumn::make('icon')
                    ->formatStateUsing(fn (string $state) => PerkForm::ICONS[$state] ?? $state),

                ToggleColumn::make('is_active')
                    ->label('Shown'),
            ])
            // the order customers see; the reorder button lets admins drag rows
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->emptyStateHeading('No perks')
            ->emptyStateDescription('Home leaves the perk cards out until you add one.')
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
