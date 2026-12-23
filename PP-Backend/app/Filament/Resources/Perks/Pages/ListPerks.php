<?php

namespace App\Filament\Resources\Perks\Pages;

use App\Filament\Resources\Perks\PerkResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPerks extends ListRecords
{
    protected static string $resource = PerkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
