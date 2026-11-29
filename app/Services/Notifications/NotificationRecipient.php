<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Domain\Companies\Models\Customer;
use App\Models\User;
use App\Rules\VenezuelanMobilePhone;

final readonly class NotificationRecipient
{
    /**
     * @param  list<string>  $copies
     */
    public function __construct(
        public ?int $userId,
        public ?int $customerId,
        public string $email,
        public ?string $verifiedPhone,
        public array $copies = [],
    ) {}

    /** @param list<string> $copies */
    public static function fromCustomer(Customer $customer, array $copies = []): self
    {
        return new self(
            $customer->user?->id,
            $customer->id,
            (string) $customer->email,
            $customer->hasVerifiedWhatsAppPhone() ? VenezuelanMobilePhone::normalize((string) $customer->phone) : null,
            $copies,
        );
    }

    public static function fromUser(User $user): self
    {
        $customer = $user->customer;

        return new self(
            $user->id, $customer?->id, $user->email,
            $customer?->hasVerifiedWhatsAppPhone() ? VenezuelanMobilePhone::normalize((string) $customer->phone) : null,
        );
    }

    public function identity(): string
    {
        return $this->customerId !== null ? 'customer:'.$this->customerId : 'user:'.$this->userId;
    }
}
