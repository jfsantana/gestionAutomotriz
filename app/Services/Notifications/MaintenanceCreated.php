<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Domain\Maintenance\Models\MaintenanceOrder;
use App\Mail\CustomerEventMail;
use App\Mail\MaintenanceOrderNotificationMail;
use Illuminate\Mail\Mailable;

final readonly class MaintenanceCreated implements NotificationEvent
{
    public function __construct(
        public int $orderId,
        public string $customerName,
        public string $vehicle,
        public string $service,
        public string $date,
        public bool $personal = false,
        public ?string $previousStatus = null,
    ) {}

    public function name(): string
    {
        return $this->previousStatus === null ? 'maintenance_created' : 'maintenance_status_changed';
    }

    public function templateKey(): ?string
    {
        return $this->previousStatus === null ? 'maintenance_created' : null;
    }

    public function parameters(): array
    {
        return [$this->customerName, $this->vehicle, $this->service, $this->date];
    }

    public function mail(): Mailable
    {
        if (! $this->personal) {
            $order = MaintenanceOrder::query()->with(['customer', 'vehicle', 'company'])->findOrFail($this->orderId);

            return new MaintenanceOrderNotificationMail($order, $this->previousStatus);
        }

        return new CustomerEventMail('Nuevo mantenimiento', $this->customerName, [
            'Vehículo' => $this->vehicle, 'Servicio' => $this->service, 'Fecha' => $this->date,
        ]);
    }

    public function idempotencyKey(): ?string
    {
        return null;
    }
}
