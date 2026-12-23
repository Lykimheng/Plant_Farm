<?php

namespace App\Filament\Resources\Perks\Pages;

use App\Filament\Resources\Perks\PerkResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPerk extends EditRecord
{
    protected static string $resource = PerkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
