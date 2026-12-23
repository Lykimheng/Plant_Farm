<?php

namespace App\Filament\Driver\Resources\Deliveries;

use App\Filament\Driver\Resources\Deliveries\Pages\ListDeliveries;
use App\Filament\Driver\Resources\Deliveries\Pages\ViewDelivery;
use App\Models\Delivery;
use App\Models\Order;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The deliveries a driver has in hand. This is the only place that shows a
 * customer's name, phone and address, and only until the delivery is finished.
 */
class DeliveryResource extends Resource
{
    protected static ?string $model = Delivery::class;

    protected static ?string $navigationLabel = 'My deliveries';

    protected static ?int $navigationSort = 3;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->inProgress()
            ->where('driver_id', Filament::auth()->id());
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canView(Model $record): bool
    {
        return $record->isInProgress() && $record->driver_id === Filament::auth()->id();
    }

    public static function getNavigationBadge(): ?string
    {
        $inProgress = static::getEloquentQuery()->count();

        return $inProgress > 0 ? (string) $inProgress : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('order.user'))
            ->defaultSort('accepted_at')
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('order.order_number')->weight(FontWeight::Bold),
                        TextColumn::make('status')
                            ->badge()
                            ->formatStateUsing(fn (string $state) => Delivery::STATUSES[$state] ?? $state)
                            ->color(fn (string $state) => Delivery::STATUS_COLORS[$state] ?? 'gray')
                            ->grow(false),
                    ]),
                    TextColumn::make('order.user.name')->icon(Heroicon::OutlinedUser),
                    TextColumn::make('order.delivery_address')->icon(Heroicon::OutlinedMapPin)->wrap(),
                    TextColumn::make('collect')
                        ->state(fn (Delivery $record) => self::collectNote($record->order))
                        ->icon(Heroicon::OutlinedBanknotes),
                ])->space(2),
            ])
            ->contentGrid(['default' => 1])
            ->recordUrl(fn (Delivery $record) => self::getUrl('view', ['record' => $record]))
            ->paginated(false)
            ->poll('15s')
            ->emptyStateIcon(Heroicon::OutlinedTruck)
            ->emptyStateHeading('Nothing to deliver')
            ->emptyStateDescription('Accept a delivery under Available and it shows up here.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeliveries::route('/'),
            'view' => ViewDelivery::route('/{record}'),
        ];
    }

    public static function collectNote(?Order $order): string
    {
        $amount = $order?->amountToCollect() ?? 0.0;

        return $amount > 0
            ? 'Collect $'.number_format($amount, 2).' in cash'
            : 'Already paid, nothing to collect';
    }
}
