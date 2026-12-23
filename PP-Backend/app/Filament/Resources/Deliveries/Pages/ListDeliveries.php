<?php

namespace App\Filament\Resources\Deliveries\Pages;

use App\Filament\Resources\Deliveries\DeliveryResource;
use App\Filament\Resources\Deliveries\Widgets\DriverTotals;
use App\Models\Delivery;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListDeliveries extends ListRecords
{
    protected static string $resource = DeliveryResource::class;

    // no create action: an order is sent out from its own page
    protected function getHeaderActions(): array
    {
        return [];
    }

    public function getTabs(): array
    {
        $count = fn (int $deliveries) => $deliveries > 0 ? (string) $deliveries : null;

        return [
            'all' => Tab::make('All'),

            'ready' => Tab::make('Waiting for a driver')
                ->badge($count(Delivery::where('status', 'ready')->count()))
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'ready')),

            'inProgress' => Tab::make('In progress')
                ->badge($count(Delivery::inProgress()->count()))
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->inProgress()),

            'failed' => Tab::make('Failed')
                ->badge($count(Delivery::needsAttention()->count()))
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->needsAttention()),
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [
            DriverTotals::class,
        ];
    }
}
