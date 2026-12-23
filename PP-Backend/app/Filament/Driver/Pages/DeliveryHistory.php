<?php

namespace App\Filament\Driver\Pages;

use App\Models\Delivery;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/** What the driver has finished, without the customers they delivered to. */
class DeliveryHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'history';

    protected static ?string $title = 'History';

    protected static ?int $navigationSort = 4;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Delivery::query()
                ->where('driver_id', Filament::auth()->id())
                ->whereIn('status', ['delivered', 'failed'])
                ->with('order')
                ->orderByRaw('COALESCE(delivered_at, failed_at) DESC'))
            ->columns([
                Stack::make([
                    Split::make([
                        TextColumn::make('order.order_number')
                            ->placeholder('Order removed')
                            ->weight(FontWeight::Bold),
                        TextColumn::make('status')
                            ->badge()
                            ->formatStateUsing(fn (string $state) => Delivery::STATUSES[$state] ?? $state)
                            ->color(fn (string $state) => Delivery::STATUS_COLORS[$state] ?? 'gray')
                            ->grow(false),
                    ]),
                    TextColumn::make('finished')
                        ->state(fn (Delivery $record) => $record->delivered_at ?? $record->failed_at)
                        ->dateTime('D, M j · g:i A')
                        ->color('gray'),
                    TextColumn::make('details')
                        ->state(fn (Delivery $record) => $this->details($record))
                        ->wrap(),
                ])->space(2),
            ])
            ->contentGrid(['default' => 1])
            ->paginated([20])
            ->defaultPaginationPageOption(20)
            ->emptyStateIcon(Heroicon::OutlinedClock)
            ->emptyStateHeading('No finished deliveries yet')
            ->emptyStateDescription('Deliveries you finish are listed here.');
    }

    private function details(Delivery $delivery): ?string
    {
        if ($delivery->status === 'failed') {
            return $delivery->failure_reason;
        }

        $time = Delivery::formatMinutes($delivery->minutesTaken());

        return collect([
            $time ? "Took {$time}" : null,
            match (true) {
                ! $delivery->cash_collected             => null,
                $delivery->cash_handed_in_at === null   => '$'.number_format($delivery->cash_collected, 2).' to hand in',
                default                                 => '$'.number_format($delivery->cash_collected, 2).' handed in',
            },
        ])->filter()->join(' · ') ?: null;
    }
}
