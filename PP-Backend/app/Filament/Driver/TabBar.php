<?php

namespace App\Filament\Driver;

use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Refreshes itself, so new deliveries show in the badge whatever page the driver has open. */
class TabBar extends Component
{
    public function render(): View
    {
        return view('filament.driver.tab-bar');
    }
}
