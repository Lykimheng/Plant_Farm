<?php

namespace App\Filament\Resources\Deliveries\Widgets;

use App\Models\Delivery;
use App\Models\User;
use App\Services\Deliveries;
use App\Services\DeliveryException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

class DriverTotals extends TableWidget
{
    protected static ?string $heading = 'Drivers';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                User::query()
                    // someone who no longer drives keeps the deliveries they made
                    ->where(fn (Builder $query) => $query->where('role', 'driver')->orWhereHas('deliveries'))
                    ->withCount([
                        'deliveries as in_progress' => fn (Builder $query) => $query->inProgress(),
                        'deliveries as delivered_today' => fn (Builder $query) => $query->deliveredToday(),
                        'deliveries as delivered_this_month' => fn (Builder $query) => $query->deliveredThisMonth(),
                        'deliveries as delivered' => fn (Builder $query) => $query->where('status', 'delivered'),
                    ])
                    ->withSum(['deliveries as cash_to_hand_in' => fn (Builder $query) => $query->cashToHandIn()], 'cash_collected')
            )
            ->defaultSort('name')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Driver')->sortable(),
                TextColumn::make('in_progress')->label('In progress'),
                TextColumn::make('delivered_today')->label('Today'),
                TextColumn::make('delivered_this_month')->label('This month')->sortable(),
                TextColumn::make('delivered')->label('All time'),

                TextColumn::make('average_time')
                    ->label('Average time')
                    ->tooltip('From accepting to delivering, this month')
                    ->state(fn (User $record) => Delivery::formatMinutes($record->averageDeliveryMinutes()))
                    ->placeholder('—'),

                TextColumn::make('cash_to_hand_in')
                    ->label('Cash to hand in')
                    ->state(fn (User $record) => (float) $record->cash_to_hand_in)
                    ->money('USD')
                    ->weight(fn (User $record) => $record->cash_to_hand_in > 0 ? 'bold' : null)
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('receiveCash')
                    ->label('Received')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->visible(fn (User $record) => $record->cash_to_hand_in > 0)
                    ->requiresConfirmation()
                    // the amount on screen is the amount that gets ticked off, even if another delivery comes in
                    ->mountUsing(fn (Component $livewire, User $record) => $livewire->mergeMountedActionArguments([
                        'amount' => (float) $record->cash_to_hand_in,
                    ]))
                    ->modalHeading(fn (User $record, array $arguments) => "Did {$record->name} hand in $".number_format($arguments['amount'] ?? 0, 2).'?')
                    ->modalDescription('Count it first. Their cash to hand in goes back to zero.')
                    ->modalSubmitActionLabel('Yes, received')
                    ->action(function (User $record, array $arguments) {
                        try {
                            app(Deliveries::class)->receiveCash($record, $arguments['amount']);
                            Notification::make()->success()->title('Cash received')->send();
                        } catch (DeliveryException $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();
                        }
                    }),
            ])
            ->poll('30s')
            ->emptyStateHeading('No drivers yet')
            ->emptyStateDescription('Create an account under Users and give it the Driver role.');
    }
}
