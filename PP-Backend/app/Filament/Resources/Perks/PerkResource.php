<?php

namespace App\Filament\Resources\Perks;

use App\Filament\Resources\Perks\Pages\CreatePerk;
use App\Filament\Resources\Perks\Pages\EditPerk;
use App\Filament\Resources\Perks\Pages\ListPerks;
use App\Filament\Resources\Perks\Schemas\PerkForm;
use App\Filament\Resources\Perks\Tables\PerksTable;
use App\Models\Perk;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PerkResource extends Resource
{
    protected static ?string $model = Perk::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    public static function form(Schema $schema): Schema
    {
        return PerkForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PerksTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPerks::route('/'),
            'create' => CreatePerk::route('/create'),
            'edit' => EditPerk::route('/{record}/edit'),
        ];
    }
}
