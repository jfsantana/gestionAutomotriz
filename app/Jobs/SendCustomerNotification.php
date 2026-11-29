<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\CustomerNotificationService;
use App\Services\Notifications\NotificationEvent;
use App\Services\Notifications\NotificationRecipient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendCustomerNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public NotificationEvent $event,
        public NotificationRecipient $recipient,
        public string $channel,
    ) {
        $this->onConnection('database')->onQueue('notifications-'.$channel);
    }

    /**
     * Execute the job.
     */
    public function handle(CustomerNotificationService $notifications): void
    {
        $notifications->deliver($this->event, $this->recipient, $this->channel);
    }
}
