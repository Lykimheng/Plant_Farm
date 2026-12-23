<?php

namespace App\Filament\Driver\Pages;

use App\Filament\Driver\Resources\Deliveries\DeliveryResource;
use App\Models\Delivery;
use App\Models\Order;
use App\Services\Deliveries;
use App\Services\DeliveryException;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Orders any driver can take. Who they're for and where they go is only shown
 * to the driver who accepts one.
 */
class AvailableDeliveries extends Page implements HasTable
{
    use InteractsWithTable;

    // deliveries this driver said "Not now" to, until they sign out
    private const HIDDEN = 'driver.hidden_deliveries';

    protected static ?string $slug = 'available';

    protected static ?string $title = 'Available';

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    public static function getNavigationBadge(): ?string
    {
        $waiting = Delivery::where('status', 'ready')->whereNotIn('id', session(self::HIDDEN, []))->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Delivery::query()
                ->where('status', 'ready')
                ->whereNotIn('id', session(self::HIDDEN, []))
                ->with('order.items'))
            ->defaultSort('ready_at')
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('order.order_number')->weight(FontWeight::Bold),
                        TextColumn::make('express')
                            ->state(fn (Delivery $record) => $record->order?->delivery_option === 'express' ? 'Express' : null)
                            ->badge()
                            ->color('danger')
                            ->grow(false),
                    ]),
                    TextColumn::make('plants')->state(fn (Delivery $record) => $this->plants($record->order))->wrap(),
                    TextColumn::make('collect')
                        ->state(fn (Delivery $record) => DeliveryResource::collectNote($record->order))
                        ->icon(Heroicon::OutlinedBanknotes),
                    TextColumn::make('ready_at')->since()->prefix('Ready ')->color('gray'),
                ])->space(2),
            ])
            ->contentGrid(['default' => 1])
            ->recordActions([
                Action::make('accept')
                    ->button()
                    ->size(Size::Large)
                    ->icon(Heroicon::Check)
                    ->action(fn (Delivery $record) => $this->accept($record)),

                Action::make('notNow')
                    ->label('Not now')
                    ->button()
                    ->size(Size::Large)
                    ->color('gray')
                    ->action(fn (Delivery $record) => session()->push(self::HIDDEN, $record->id)),
            ])
            ->paginated(false)
            ->poll('10s')
            ->emptyStateIcon(Heroicon::OutlinedInboxArrowDown)
            ->emptyStateHeading('Nothing waiting right now')
            ->emptyStateDescription('New deliveries show up here by themselves.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('showHidden')
                ->label('Show hidden')
                ->color('gray')
                ->icon(Heroicon::OutlinedEye)
                ->visible(fn () => Delivery::where('status', 'ready')->whereIn('id', session(self::HIDDEN, []))->exists())
                ->action(fn () => session()->forget(self::HIDDEN)),
        ];
    }

    /**
     * Also finds a delivery that has just been taken or withdrawn, so tapping
     * Accept a moment too late says so instead of doing nothing.
     */
    protected function resolveTableRecord(?string $key): Model|array|null
    {
        return $key === null ? null : Delivery::findOr($key, fn () => (new Delivery)->forceFill(['id' => (int) $key]));
    }

    private function accept(Delivery $delivery): void
    {
        try {
            app(Deliveries::class)->accept($delivery, Filament::auth()->user());
        } catch (DeliveryException $e) {
            Notification::make()->warning()->title($e->getMessage())->send();

            return;
        }

        Notification::make()->success()->title("It's yours")->body('Pick the order up from the shop first.')->send();

        $this->redirect(DeliveryResource::getUrl('view', ['record' => $delivery]));
    }

    private function plants(?Order $order): string
    {
        return $order?->items->map(fn ($item) => "{$item->quantity} × {$item->plant_name}")->join(', ') ?? '';
    }
}
