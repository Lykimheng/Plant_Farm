<?php

namespace App\Filament\Driver\Resources\Deliveries\Pages;

use App\Filament\Driver\Resources\Deliveries\DeliveryResource;
use Filament\Resources\Pages\ListRecords;

class ListDeliveries extends ListRecords
{
    protected static string $resource = DeliveryResource::class;

    protected static ?string $title = 'My deliveries';
}
