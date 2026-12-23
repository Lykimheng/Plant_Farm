<?php

namespace App\Filament\Resources\Deliveries\Tables;

use App\Filament\Resources\Deliveries\DeliveryActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Delivery;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DeliveriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['order.user', 'driver']))
            ->columns([
                TextColumn::make('order.order_number')
                    ->label('Order')
                    ->placeholder('Customer deleted')
                    ->description(fn (Delivery $record) => $record->order?->user?->name)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('order', fn (Builder $order) => $order
                        ->where('order_number', 'like', "%{$search}%")
                        ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', "%{$search}%")))),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => Delivery::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => Delivery::STATUS_COLORS[$state] ?? 'gray')
                    ->description(fn (Delivery $record) => $record->status === 'failed' ? $record->failure_reason : null)
                    ->wrap(),

                TextColumn::make('driver_name')
                    ->label('Driver')
                    ->state(fn (Delivery $record) => $record->driverFullName())
                    ->placeholder('Nobody yet')
                    ->searchable(),

                TextColumn::make('ready_at')
                    ->label('Ready')
                    ->dateTime('M j, g:i A')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('accepted_at')
                    ->label('Accepted')
                    ->dateTime('M j, g:i A')
                    ->placeholder('—')
                    ->sortable(),

                TextColumn::make('picked_up_at')
                    ->label('Picked up')
                    ->dateTime('M j, g:i A')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('delivered_at')
                    ->label('Delivered')
                    ->dateTime('M j, g:i A')
                    ->placeholder('—')
                    ->description(fn (Delivery $record) => Delivery::formatMinutes($record->minutesTaken()))
                    ->sortable(),

                TextColumn::make('cash_collected')
                    ->label('Cash')
                    ->money('USD')
                    ->placeholder('—')
                    ->description(fn (Delivery $record) => match (true) {
                        ! $record->cash_collected          => null,
                        $record->cash_handed_in_at === null => 'With driver',
                        default                             => 'Handed in',
                    }),
            ])
            ->defaultSort('ready_at', 'desc')
            ->filters([
                SelectFilter::make('driver')->relationship('driver', 'name'),
            ])
            ->recordUrl(fn (Delivery $record) => $record->order_id
                ? OrderResource::getUrl('edit', ['record' => $record->order_id])
                : null)
            ->recordActions([
                DeliveryActions::assign(),
                ActionGroup::make([
                    DeliveryActions::markDelivered(),
                    DeliveryActions::withdraw(),
                ]),
            ])
            ->poll('15s')
            ->emptyStateHeading('No deliveries here')
            ->emptyStateDescription('Open a confirmed order and choose “Ready for delivery” to offer it to the drivers.');
    }
}
