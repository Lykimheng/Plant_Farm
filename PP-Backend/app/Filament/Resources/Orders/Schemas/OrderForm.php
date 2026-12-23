<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Models\Delivery;
use App\Models\Order;
use App\Services\Deliveries;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderForm
{
    public const STATUSES = [
        'pending'   => 'Pending',
        'confirmed' => 'Confirmed',
        'preparing' => 'Preparing',
        'inTransit' => 'In Transit',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'rejected'  => 'Rejected',
    ];

    public const PAYMENT_METHODS = [
        'aba'  => 'ABA KHQR', // orders placed before ABA Pay and KHQR became one method
        'khqr' => 'ABA KHQR',
        'card' => 'Credit/Debit Card',
        'cod'  => 'Cash on delivery',
    ];

    public const DELIVERY_OPTIONS = [
        'standard' => 'Standard',
        'express'  => 'Express',
    ];

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Order')
                    ->columns(2)
                    ->schema([
                        TextInput::make('order_number')
                            ->disabled(),

                        Select::make('status')
                            ->options(self::STATUSES)
                            ->required()
                            ->native(false)
                            // the delivery moves these on, along with the payment and the driver's list
                            ->disableOptionWhen(fn (string $value, ?Order $record) => self::isOutForDelivery($record)
                                && ! in_array($value, [$record->status, 'cancelled', 'rejected'], true))
                            ->helperText(fn (?Order $record) => self::isOutForDelivery($record)
                                ? 'The delivery moves this along. Cancelling or rejecting takes the order back from the driver.'
                                : 'Confirmed / In Transit / Delivered / Cancelled / Rejected notify the customer in-app.'),

                        TextInput::make('total')
                            ->numeric()
                            ->prefix('$')
                            ->disabled(),
                    ]),

                Section::make('Deliver to')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('user.name')
                            ->label('Customer')
                            ->columnSpanFull(),

                        TextEntry::make('delivery_address')
                            ->label('Address')
                            ->placeholder('Not recorded')
                            ->columnSpanFull(),

                        TextEntry::make('contact_phone')
                            ->label('Phone')
                            ->placeholder('Not recorded')
                            ->url(fn (?string $state) => filled($state) ? 'tel:'.preg_replace('/[^0-9+]/', '', $state) : null),

                        TextEntry::make('delivery_option')
                            ->label('Delivery')
                            ->placeholder('Not recorded')
                            ->formatStateUsing(fn (string $state) => self::DELIVERY_OPTIONS[$state] ?? $state),

                        TextEntry::make('delivery_notes')
                            ->label('Notes for the driver')
                            ->placeholder('None')
                            ->columnSpanFull(),

                        TextEntry::make('map')
                            ->state(fn (?Order $record) => $record?->hasLocation() ? 'Open in Google Maps' : null)
                            ->placeholder('No exact location, so the driver goes by the address')
                            ->url(fn (?Order $record) => $record?->hasLocation()
                                ? "https://www.google.com/maps/search/?api=1&query={$record->latitude},{$record->longitude}"
                                : null)
                            ->openUrlInNewTab()
                            ->columnSpanFull(),
                    ]),

                Section::make('Delivery')
                    ->columns(3)
                    ->visible(fn (?Order $record) => $record?->delivery !== null)
                    // follows the driver while the page is open
                    ->extraAttributes(['wire:poll.15s' => ''])
                    ->schema([
                        TextEntry::make('delivery.status')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (string $state) => Delivery::STATUSES[$state] ?? $state)
                            ->color(fn (string $state) => Delivery::STATUS_COLORS[$state] ?? 'gray'),

                        TextEntry::make('driver')
                            ->state(fn (?Order $record) => $record?->delivery?->driverFullName())
                            ->placeholder('Nobody yet'),

                        TextEntry::make('delivery.cash_collected')
                            ->label('Cash collected')
                            ->money('USD')
                            ->placeholder('—')
                            ->belowContent(fn (?Order $record) => match (true) {
                                ! $record?->delivery?->cash_collected          => null,
                                $record->delivery->cash_handed_in_at === null => 'Still with the driver',
                                default                                        => 'Handed in',
                            }),

                        TextEntry::make('delivery.ready_at')->label('Ready')->dateTime('M j, g:i A'),
                        TextEntry::make('delivery.accepted_at')->label('Accepted')->dateTime('M j, g:i A')->placeholder('—'),
                        TextEntry::make('delivery.picked_up_at')->label('Picked up')->dateTime('M j, g:i A')->placeholder('—'),
                        TextEntry::make('delivery.delivered_at')->label('Delivered')->dateTime('M j, g:i A')->placeholder('—'),

                        TextEntry::make('time_taken')
                            ->label('Time taken')
                            ->state(fn (?Order $record) => Delivery::formatMinutes($record?->delivery?->minutesTaken()))
                            ->visible(fn (?Order $record) => $record?->delivery?->minutesTaken() !== null),

                        TextEntry::make('delivery.failed_at')
                            ->label("Last time it couldn't be delivered")
                            ->dateTime('M j, g:i A')
                            ->belowContent(fn (?Order $record) => $record?->delivery?->failure_reason)
                            ->visible(fn (?Order $record) => $record?->delivery?->failed_at !== null)
                            ->columnSpanFull(),

                        ImageEntry::make('delivery.photo')
                            ->label('Photo')
                            ->disk(Delivery::PHOTO_DISK)
                            ->visibility('private')
                            ->imageHeight(220)
                            ->visible(fn (?Order $record) => filled($record?->delivery?->photo))
                            ->columnSpanFull(),
                    ]),

                // set by ABA PayWay's own confirmation or by the driver who takes the cash, so read-only here
                Section::make('Payment')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('payment_method')
                            ->label('Method')
                            ->formatStateUsing(fn (?string $state) => self::PAYMENT_METHODS[$state] ?? $state),

                        TextEntry::make('payment_status')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (?string $state) => ucfirst((string) $state))
                            ->color(fn (?string $state) => $state === 'paid' ? 'success' : 'warning'),

                        TextEntry::make('paid_at')
                            ->label('Paid')
                            ->dateTime('M j, Y g:i A')
                            ->placeholder('—'),
                    ]),

                Section::make('Items')
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->columns(3)
                            ->schema([
                                TextEntry::make('plant_name')->label('Plant'),
                                TextEntry::make('quantity')->label('Qty'),
                                TextEntry::make('price')->money('USD'),
                            ]),
                    ]),
            ]);
    }

    private static function isOutForDelivery(?Order $record): bool
    {
        return app(Deliveries::class)->isOpen($record?->delivery);
    }
}
