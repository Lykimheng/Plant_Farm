<?php

namespace App\Filament\Resources\Deliveries;

use App\Filament\Resources\Deliveries\Pages\ListDeliveries;
use App\Filament\Resources\Deliveries\Tables\DeliveriesTable;
use App\Filament\Resources\Deliveries\Widgets\DriverTotals;
use App\Models\Delivery;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class DeliveryResource extends Resource
{
    protected static ?string $model = Delivery::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    public static function table(Table $table): Table
    {
        return DeliveriesTable::configure($table);
    }

    public static function canCreate(): bool
    {
        return false;   // orders are sent out from their own page
    }

    /** Deliveries that failed and are waiting for the shop to do something. */
    public static function getNavigationBadge(): ?string
    {
        $failed = Delivery::needsAttention()->count();

        return $failed > 0 ? (string) $failed : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Not delivered, needs attention';
    }

    public static function getWidgets(): array
    {
        return [
            DriverTotals::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeliveries::route('/'),
        ];
    }
}
