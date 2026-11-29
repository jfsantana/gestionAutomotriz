<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Mail\CustomerEventMail;
use Illuminate\Mail\Mailable;

final readonly class AccountChanged implements NotificationEvent
{
    public function __construct(
        public string $customerName,
        public string $change,
        public string $occurredAt,
    ) {}

    public function name(): string
    {
        return 'account_changed';
    }

    public function templateKey(): string
    {
        return 'account_changed';
    }

    public function parameters(): array
    {
        return [$this->customerName, $this->change, $this->occurredAt];
    }

    public function mail(): Mailable
    {
        return new CustomerEventMail('Actualización de tu cuenta', $this->customerName, [
            'Cambio' => $this->change, 'Fecha y hora' => $this->occurredAt,
        ]);
    }

    public function idempotencyKey(): ?string
    {
        return null;
    }
}
