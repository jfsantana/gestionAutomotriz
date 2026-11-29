<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Mail\CustomerEventMail;
use Illuminate\Mail\Mailable;

final readonly class MaintenanceChanged implements NotificationEvent
{
    public function __construct(
        public string $customerName,
        public string $vehicle,
        public string $service,
        public string $date,
        public bool $deleted = false,
    ) {}

    public function name(): string
    {
        return $this->deleted ? 'maintenance_deleted' : 'maintenance_updated';
    }

    public function templateKey(): ?string
    {
        return null;
    }

    public function parameters(): array
    {
        return [];
    }

    public function mail(): Mailable
    {
        return new CustomerEventMail(
            $this->deleted ? 'Mantenimiento eliminado' : 'Mantenimiento actualizado',
            $this->customerName,
            ['Vehículo' => $this->vehicle, 'Servicio' => $this->service, 'Fecha' => $this->date],
        );
    }

    public function idempotencyKey(): ?string
    {
        return null;
    }
}
