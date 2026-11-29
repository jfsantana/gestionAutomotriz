<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Domain\Maintenance\Models\MaintenanceOrder;
use App\Mail\MaintenanceReminderMail;
use Illuminate\Mail\Mailable;

final readonly class MaintenanceReminder implements NotificationEvent
{
    public function __construct(
        public int $orderId,
        public string $customerName,
        public string $vehicle,
        public string $service,
        public string $due,
    ) {}

    public function name(): string
    {
        return 'maintenance_reminder';
    }

    public function templateKey(): string
    {
        return 'maintenance_reminder';
    }

    public function parameters(): array
    {
        return [$this->customerName, $this->vehicle, $this->service, $this->due];
    }

    public function mail(): Mailable
    {
        $order = MaintenanceOrder::query()->with(['customer', 'vehicle', 'company'])->findOrFail($this->orderId);

        return new MaintenanceReminderMail($order);
    }

    public function idempotencyKey(): string
    {
        return 'maintenance-reminder:'.$this->orderId;
    }
}
