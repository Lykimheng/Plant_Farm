<?php

namespace App\Filament\Driver\Pages;

use Filament\Pages\Dashboard;

class Home extends Dashboard
{
    protected static ?string $title = 'Home';

    protected static ?int $navigationSort = 1;

    public function getColumns(): int|array
    {
        return 1;
    }
}
