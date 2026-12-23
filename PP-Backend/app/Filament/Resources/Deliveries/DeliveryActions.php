<?php

namespace App\Filament\Resources\Deliveries;

use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use App\Services\Deliveries;
use App\Services\DeliveryException;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

/**
 * What the shop can do with a delivery. The order page and the deliveries list
 * share these, so the record is either the order or its delivery.
 */
class DeliveryActions
{
    public static function sendOut(): Action
    {
        return Action::make('sendOut')
            ->label('Ready for delivery')
            ->icon(Heroicon::OutlinedTruck)
            ->visible(fn (Order $record) => app(Deliveries::class)->canGoOut($record))
            ->modalHeading(fn (Order $record) => "Send out order #{$record->order_number}")
            ->modalDescription(fn (Order $record) => self::paymentNote($record))
            ->modalSubmitActionLabel('Send out')
            ->modalWidth(Width::Large)
            ->schema([self::driverField()])
            ->action(fn (Order $record, array $data, Component $livewire) => self::attempt(
                $record,
                $livewire,
                fn (Deliveries $deliveries) => $deliveries->markReady($record, User::find($data['driver_id'])),
                filled($data['driver_id']) ? 'Given to the driver' : 'Waiting for a driver to accept it',
            ));
    }

    /** Choosing a driver, changing them, and sending a failed delivery out again are the same step. */
    public static function assign(): Action
    {
        return Action::make('assign')
            ->label(fn (Model $record) => match (self::delivery($record)?->status) {
                'ready'  => 'Assign a driver',
                'failed' => 'Try again',
                default  => 'Change driver',
            })
            ->icon(fn (Model $record) => self::delivery($record)?->status === 'failed'
                ? Heroicon::OutlinedArrowPath
                : Heroicon::OutlinedUser)
            ->visible(fn (Model $record) => app(Deliveries::class)->isOpen(self::delivery($record)))
            ->modalDescription(fn (Model $record) => match (self::delivery($record)?->status) {
                'accepted' => 'The new driver takes over straight away and the current one no longer sees the customer.',
                'pickedUp' => 'The current driver already has the plants, so make sure the new one gets them.',
                'failed'   => self::delivery($record)->driverFullName().' couldn\'t deliver it: '.self::delivery($record)->failure_reason,
                default    => null,
            })
            ->modalSubmitActionLabel(fn (Model $record) => self::delivery($record)?->status === 'failed' ? 'Send out again' : 'Save')
            ->modalWidth(Width::Large)
            ->fillForm(fn (Model $record) => ['driver_id' => self::delivery($record)?->driver_id])
            ->schema([self::driverField()])
            ->action(fn (Model $record, array $data, Component $livewire) => self::attempt(
                $record,
                $livewire,
                fn (Deliveries $deliveries) => $deliveries->assign(self::delivery($record), User::find($data['driver_id'])),
                filled($data['driver_id']) ? 'Given to the driver' : 'Waiting for a driver to accept it',
            ));
    }

    public static function markDelivered(): Action
    {
        return Action::make('markDelivered')
            ->label('Mark as delivered')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('gray')
            ->visible(fn (Model $record) => app(Deliveries::class)->isOpen(self::delivery($record)))
            ->modalDescription("For when the driver can't do it on their phone, or the customer picked the order up from you.")
            ->modalWidth(Width::Large)
            ->schema(function (Model $record) {
                $delivery = self::delivery($record);
                $amount = $delivery?->order?->amountToCollect() ?? 0.0;

                return $amount > 0 ? [
                    Checkbox::make('cash')
                        ->label('$'.number_format($amount, 2).' was collected in cash')
                        ->helperText($delivery->isInProgress()
                            ? "It's added to the cash {$delivery->driverFullName()} has to hand in."
                            : null)
                        ->accepted(),
                ] : [];
            })
            ->action(fn (Model $record, array $data, Component $livewire) => self::attempt(
                $record,
                $livewire,
                fn (Deliveries $deliveries) => $deliveries->deliver(self::delivery($record), null, (bool) ($data['cash'] ?? false)),
                'Marked as delivered',
            ));
    }

    public static function withdraw(): Action
    {
        return Action::make('withdraw')
            ->label('Take back')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (Model $record) => self::delivery($record)?->status === 'ready')
            ->requiresConfirmation()
            ->modalDescription('Drivers no longer see this order. You can send it out again later.')
            ->action(fn (Model $record, Component $livewire) => self::attempt(
                $record,
                $livewire,
                fn (Deliveries $deliveries) => $deliveries->withdraw(self::delivery($record)),
                'Taken back from the drivers',
            ));
    }

    // MARK: - Helpers

    private static function delivery(Model $record): ?Delivery
    {
        return $record instanceof Order ? $record->delivery : $record;
    }

    private static function driverField(): Select
    {
        return Select::make('driver_id')
            ->label('Driver')
            ->options(fn () => User::where('role', 'driver')->orderBy('name')->pluck('name', 'id'))
            ->searchable()
            ->placeholder('Any driver can accept it')
            ->helperText(fn () => User::where('role', 'driver')->exists()
                ? 'Leave this empty to offer it to every driver.'
                : 'There are no drivers yet. Create an account under Users and give it the Driver role.');
    }

    private static function paymentNote(Order $order): string
    {
        $amount = '$'.number_format($order->amountToCollect(), 2);

        return match (true) {
            $order->payment_status === 'paid' => 'This order is paid, so the driver has nothing to collect.',
            $order->payment_method === 'cod'  => "The driver collects {$amount} in cash.",
            default                           => "The customer chose to pay online but hasn't yet. If you send it out now, the driver collects {$amount} in cash.",
        };
    }

    private static function attempt(Model $record, Component $livewire, Closure $step, string $done): void
    {
        try {
            $step(app(Deliveries::class));
            Notification::make()->success()->title($done)->send();
        } catch (DeliveryException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }

        if ($record->exists && $record->newQuery()->whereKey($record->getKey())->exists()) {
            $record->refresh();
        }

        if ($livewire instanceof EditOrder) {
            $livewire->showCurrentStatus();
        }
    }
}
