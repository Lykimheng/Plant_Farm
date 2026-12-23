<?php

namespace App\Jobs;

use App\Models\AppNotification;
use App\Models\PushDevice;
use App\Services\ApplePush;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Shows one in-app order notification on one of the customer's phones, in that phone's language. */
class SendOrderPush implements ShouldQueue
{
    use Queueable;

    // when Apple's server has trouble, it wants a quarter of an hour before the next try
    public int $tries = 3;
    public int $backoff = 900;

    // signed out, or the notification or account was deleted in the meantime
    public bool $deleteWhenMissingModels = true;

    public int $expiresAt;

    public function __construct(
        public PushDevice $device,
        public AppNotification $notification,
        public string $message,
        public string $orderNumber,
    ) {
        $this->expiresAt = now()->addDay()->timestamp;
    }

    public function handle(ApplePush $apple): void
    {
        // the queue worker was off for a day; by now this is old news
        if (now()->timestamp >= $this->expiresAt) {
            return;
        }

        $language = $this->device->language;

        $apple->send($this->device, [
            'aps' => [
                'alert' => [
                    'title' => __($this->notification->title, [], $language),
                    'body'  => __($this->message, ['number' => $this->orderNumber], $language),
                ],
                'sound'     => 'default',
                'thread-id' => $this->orderNumber,
            ],
            'order_number' => $this->orderNumber,
            'type'         => $this->notification->type,
        ], "notification-{$this->notification->id}", $this->expiresAt);
    }
}
