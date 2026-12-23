<?php

namespace App\Filament\Driver\Widgets;

use App\Filament\Driver\Pages\AvailableDeliveries;
use App\Filament\Driver\Resources\Deliveries\DeliveryResource;
use App\Models\Delivery;
use App\Services\Deliveries;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class DeliveryStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = '15s';

    protected int|array|null $columns = ['default' => 2, 'md' => 3];

    protected function getStats(): array
    {
        $driver = Filament::auth()->user();

        $waiting = Delivery::where('status', 'ready')->count();
        $inProgress = $driver->deliveries()->inProgress()->count();
        $cash = app(Deliveries::class)->cashToHandIn($driver);

        return [
            Stat::make('Available', (string) $waiting)
                ->description($waiting > 0 ? 'Waiting for a driver' : 'Nothing waiting')
                ->color($waiting > 0 ? 'warning' : 'gray')
                ->url(AvailableDeliveries::getUrl()),

            Stat::make('My deliveries', (string) $inProgress)
                ->description($inProgress > 0 ? 'To finish' : 'Nothing to finish')
                ->color($inProgress > 0 ? 'primary' : 'gray')
                ->url(DeliveryResource::getUrl()),

            Stat::make('Delivered today', (string) $driver->deliveries()->deliveredToday()->count()),

            Stat::make('This month', (string) $driver->deliveries()->deliveredThisMonth()->count())
                ->description('Delivered'),

            Stat::make('Average time', Delivery::formatMinutes($driver->averageDeliveryMinutes()) ?? '—')
                ->description('Accepted to delivered, this month'),

            Stat::make('Cash to hand in', '$'.number_format($cash, 2))
                ->description($cash > 0 ? 'Give it to the shop' : 'Nothing to hand in')
                ->color($cash > 0 ? 'warning' : 'gray'),
        ];
    }
}
