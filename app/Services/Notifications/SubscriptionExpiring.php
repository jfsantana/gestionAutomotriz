<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Mail\CustomerEventMail;
use Illuminate\Mail\Mailable;

final readonly class SubscriptionExpiring implements NotificationEvent
{
    public function __construct(
        public string $subscriptionKey,
        public string $customerName,
        public string $plan,
        public string $expiresAt,
    ) {}

    public function name(): string
    {
        return 'subscription_expiring';
    }

    public function templateKey(): string
    {
        return 'subscription_expiring';
    }

    public function parameters(): array
    {
        return [$this->customerName, $this->plan, $this->expiresAt];
    }

    public function mail(): Mailable
    {
        return new CustomerEventMail('Vencimiento de tu suscripción', $this->customerName, [
            'Plan' => $this->plan, 'Fecha de vencimiento' => $this->expiresAt,
        ]);
    }

    public function idempotencyKey(): string
    {
        return 'subscription-expiry:'.$this->subscriptionKey;
    }
}
