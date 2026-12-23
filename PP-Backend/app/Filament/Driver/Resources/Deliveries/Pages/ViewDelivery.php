<?php

namespace App\Filament\Driver\Resources\Deliveries\Pages;

use App\Filament\Driver\Pages\DeliveryHistory;
use App\Filament\Driver\Resources\Deliveries\DeliveryResource;
use App\Models\Delivery;
use App\Services\Deliveries;
use App\Services\DeliveryException;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ViewDelivery extends ViewRecord
{
    private const OTHER_REASON = 'Something else';

    private const FAILURE_REASONS = [
        "The customer didn't answer",
        "I couldn't find the address",
        "The customer didn't want the order",
        "The customer couldn't pay",
        'The plants were damaged',
        "I can't finish this delivery",
        self::OTHER_REASON,
    ];

    protected static string $resource = DeliveryResource::class;

    public function getTitle(): string
    {
        return (string) $this->getRecord()->order?->order_number;
    }

    public function getSubheading(): ?string
    {
        $delivery = $this->getRecord();

        return $delivery->status === 'pickedUp'
            ? 'On the way since '.$this->time($delivery->picked_up_at)
            : 'Accepted at '.$this->time($delivery->accepted_at).'. Pick it up from the shop.';
    }

    /** Going back in the browser can lead to a delivery that's finished or no longer theirs. */
    protected function resolveRecord(int|string $key): Model
    {
        try {
            return parent::resolveRecord($key);
        } catch (ModelNotFoundException) {
            abort(new RedirectResponse(DeliveryResource::getUrl()));
        }
    }

    /**
     * Runs before every update of the page, so a customer's details disappear
     * as soon as the shop gives the delivery to someone else or cancels it.
     */
    public function hydrate(): void
    {
        $delivery = $this->getRecord();

        if (DeliveryResource::canView($delivery)) {
            return;
        }

        if ($delivery->status !== 'delivered') {
            Notification::make()
                ->warning()
                ->title('This delivery is no longer yours')
                ->body('The shop cancelled it or gave it to another driver. Check with them if you have the plants.')
                ->persistent()
                ->send();
        }

        $this->redirect(DeliveryResource::getUrl());
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Callout::make(fn (Delivery $record) => DeliveryResource::collectNote($record->order))
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->color(fn (Delivery $record) => $record->order->amountToCollect() > 0 ? 'warning' : 'success')
                    ->extraAttributes(['wire:poll.15s' => '']),

                Section::make('Deliver to')
                    ->schema([
                        TextEntry::make('order.user.name')
                            ->hiddenLabel()
                            ->weight(FontWeight::Bold)
                            ->size(TextSize::Large),

                        TextEntry::make('order.delivery_address')
                            ->hiddenLabel()
                            ->icon(Heroicon::OutlinedMapPin),

                        Callout::make('Note from the customer')
                            ->description(fn (Delivery $record) => $record->order->delivery_notes)
                            ->info()
                            ->visible(fn (Delivery $record) => filled($record->order->delivery_notes)),

                        View::make('filament.driver.map')
                            ->viewData(fn (Delivery $record) => [
                                'latitude'  => $record->order->latitude,
                                'longitude' => $record->order->longitude,
                            ]),

                        Actions::make([
                            Action::make('call')
                                ->label(fn (Delivery $record) => 'Call '.$record->order->contact_phone)
                                ->icon(Heroicon::Phone)
                                ->url(fn (Delivery $record) => 'tel:'.preg_replace('/[^0-9+]/', '', $record->order->contact_phone))
                                ->visible(fn (Delivery $record) => filled($record->order->contact_phone)),
                        ])->fullWidth(),

                        Actions::make([
                            Action::make('googleMaps')
                                ->label('Google Maps')
                                ->icon(Heroicon::OutlinedMap)
                                ->color('gray')
                                ->url(fn (Delivery $record) => 'https://www.google.com/maps/dir/?api=1&destination='.$this->destination($record))
                                ->openUrlInNewTab(),

                            Action::make('appleMaps')
                                ->label('Apple Maps')
                                ->icon(Heroicon::OutlinedMap)
                                ->color('gray')
                                ->url(fn (Delivery $record) => 'https://maps.apple.com/?daddr='.$this->destination($record))
                                ->openUrlInNewTab(),
                        ])->fullWidth(),
                    ]),

                Section::make('Plants')
                    ->schema([
                        RepeatableEntry::make('order.items')
                            ->hiddenLabel()
                            ->contained(false)
                            ->schema([
                                TextEntry::make('plant_name')
                                    ->hiddenLabel()
                                    ->formatStateUsing(fn ($record, string $state) => "{$record->quantity} × {$state}"),
                            ]),
                    ]),

                Actions::make([
                    $this->pickUpAction(),
                    $this->deliverAction(),
                    $this->failAction(),
                ])->fullWidth()->extraAttributes(['class' => 'driver-steps']),
            ]);
    }

    private function pickUpAction(): Action
    {
        return Action::make('pickUp')
            ->label('Picked up')
            ->icon(Heroicon::Check)
            ->visible(fn (Delivery $record) => $record->status === 'accepted')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedTruck)
            ->modalHeading('Do you have the plants?')
            ->modalDescription("The customer is told that you're on the way.")
            ->modalSubmitActionLabel('Yes, on my way')
            ->action(fn (Delivery $record) => $this->attempt(
                fn (Deliveries $deliveries, $driver) => $deliveries->pickUp($record, $driver),
                fn () => Notification::make()->success()->title('Drive safely')->send(),
            ));
    }

    private function deliverAction(): Action
    {
        return Action::make('deliver')
            ->label('Delivered')
            ->icon(Heroicon::Check)
            ->color('success')
            ->visible(fn (Delivery $record) => $record->status === 'pickedUp')
            ->modalHeading('Finish this delivery')
            ->modalSubmitActionLabel('Delivered')
            ->schema([
                Checkbox::make('cash')
                    ->label(fn (Delivery $record) => 'I collected $'.number_format($record->order->amountToCollect(), 2).' in cash')
                    ->visible(fn (Delivery $record) => $record->order->amountToCollect() > 0)
                    ->accepted()
                    ->validationMessages(['accepted' => "Collect the cash before you finish. If the customer can't pay, choose Couldn't deliver."]),

                FileUpload::make('photo')
                    ->label('Photo (optional)')
                    ->placeholder('<span class="filepond--label-action">Take a photo</span>')
                    ->helperText('The plants where you left them. The customer sees it too.')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    // opens the camera straight away on a phone
                    ->extraInputAttributes(['capture' => 'environment'])
                    ->maxSize(8192)
                    ->disk(Delivery::PHOTO_DISK)
                    ->visibility('private')
                    ->preventFilePathTampering()
                    ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file) => $this->storePhoto($file)),
            ])
            ->action(function (Delivery $record, array $data) {
                $photo = $data['photo'] ?? null;

                $this->attempt(
                    fn (Deliveries $deliveries, $driver) => $deliveries->deliver($record, $driver, (bool) ($data['cash'] ?? false), $photo),
                    function () {
                        Notification::make()->success()->title('Delivered. Thank you!')->send();
                        $this->redirect(DeliveryResource::getUrl());
                    },
                    // the photo was stored before the delivery was refused
                    fn () => $photo && Storage::disk(Delivery::PHOTO_DISK)->delete($photo),
                );
            });
    }

    private function failAction(): Action
    {
        return Action::make('fail')
            ->label("Couldn't deliver")
            ->icon(Heroicon::XMark)
            ->color('gray')
            ->modalHeading("Couldn't deliver it?")
            ->modalDescription('Tell the shop what happened. They decide what to do next.')
            ->modalSubmitActionLabel('Tell the shop')
            ->schema([
                Radio::make('reason')
                    ->hiddenLabel()
                    ->options(array_combine(self::FAILURE_REASONS, self::FAILURE_REASONS))
                    ->required()
                    ->live(),

                Textarea::make('details')
                    ->label('What happened?')
                    ->maxLength(250)
                    ->rows(3)
                    ->visible(fn (Get $get) => $get('reason') === self::OTHER_REASON)
                    ->required(),
            ])
            ->action(function (Delivery $record, array $data) {
                $hasPlants = $record->status === 'pickedUp';

                $this->attempt(
                    fn (Deliveries $deliveries, $driver) => $deliveries->fail($record, $driver, $data['details'] ?? $data['reason']),
                    function () use ($hasPlants) {
                        Notification::make()
                            ->success()
                            ->title('The shop has been told')
                            ->body($hasPlants ? 'Bring the plants back unless they say otherwise.' : null)
                            ->send();
                        $this->redirect(DeliveryHistory::getUrl());
                    },
                );
            });
    }

    // MARK: - Helpers

    private function attempt(Closure $step, Closure $done, ?Closure $refused = null): void
    {
        try {
            $step(app(Deliveries::class), Filament::auth()->user());
        } catch (DeliveryException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $refused && $refused();

            return;
        }

        $this->getRecord()->refresh();
        $done();
    }

    /** Keeps the picture alone, because phones also write the spot where it was taken into the file. */
    private function storePhoto(TemporaryUploadedFile $file): string
    {
        $picture = imagecreatefromstring($file->get());

        $turn = match (@exif_read_data($file->getRealPath())['Orientation'] ?? null) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        ob_start();
        imagejpeg($turn ? imagerotate($picture, $turn, 0) : $picture, null, 85);

        $path = 'deliveries/'.Str::ulid().'.jpg';
        Storage::disk(Delivery::PHOTO_DISK)->put($path, ob_get_clean());
        $file->delete();

        return $path;
    }

    /** The exact spot when the order has one, or else the address for the maps app to look up. */
    private function destination(Delivery $delivery): string
    {
        $order = $delivery->order;

        return rawurlencode($order->hasLocation()
            ? "{$order->latitude},{$order->longitude}"
            : $order->delivery_address);
    }

    private function time($value): string
    {
        return (string) $value?->copy()->timezone(config('shop.timezone'))->format('g:i A');
    }
}
