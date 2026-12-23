<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Deliveries\DeliveryActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Schemas\OrderForm;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditOrder extends EditRecord
{
    protected static string $resource = OrderResource::class;

    /** The status this page last showed. */
    public ?string $shownStatus = null;

    protected function getHeaderActions(): array
    {
        return [
            DeliveryActions::sendOut(),
            DeliveryActions::assign(),
            DeliveryActions::markDelivered(),
            DeliveryActions::withdraw(),
        ];
    }

    public function showCurrentStatus(): void
    {
        $this->refreshFormData(['status']);
        $this->shownStatus = $this->getRecord()->status;
    }

    protected function afterFill(): void
    {
        $this->shownStatus = $this->getRecord()->status;
    }

    protected function afterSave(): void
    {
        $this->shownStatus = $this->getRecord()->status;
    }

    /** A driver or the customer may have moved the order on while this page was open. */
    protected function beforeValidate(): void
    {
        $status = $this->getRecord()->status;

        if ($status === $this->shownStatus) {
            return;
        }

        $this->showCurrentStatus();

        Notification::make()
            ->warning()
            ->title('This order has moved on')
            ->body('It is now '.OrderForm::STATUSES[$status].'. Nothing was saved, so check it and try again.')
            ->send();

        $this->halt();
    }
}
