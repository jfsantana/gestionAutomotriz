<?php

declare(strict_types=1);

namespace App\Observers;

use App\Domain\Companies\Models\Customer;
use App\Services\CustomerNotificationService;

class CustomerNotificationObserver
{
    public function __construct(private CustomerNotificationService $notifications) {}

    public function updated(Customer $customer): void
    {
        if ($customer->wasChanged(['full_name', 'email', 'phone', 'document_type', 'document_number', 'customer_type', 'notes'])) {
            $this->notifications->accountChanged($customer, 'Se actualizaron los datos de tu perfil.');
        }
    }
}
