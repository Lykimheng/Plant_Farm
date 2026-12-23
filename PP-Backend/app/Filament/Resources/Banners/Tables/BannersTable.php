<?php

namespace App\Filament\Resources\Banners\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class BannersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('image')
                    ->disk('banners')
                    ->imageWidth(128)
                    ->imageHeight(72),

                TextColumn::make('description')
                    ->searchable()
                    ->wrap(),

                TextColumn::make('plant.name')
                    ->label('Opens plant')
                    ->placeholder('—'),

                ToggleColumn::make('is_active')
                    ->label('Shown'),
            ])
            // the order customers see; the reorder button lets admins drag rows
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->emptyStateHeading('No banners')
            ->emptyStateDescription('Home opens without the banner carousel until you add one.')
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
