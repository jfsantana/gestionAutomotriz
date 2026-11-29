<?php

declare(strict_types=1);

namespace App\Observers;

use App\Domain\Maintenance\Models\MaintenanceOrder;
use App\Services\CustomerNotificationService;

class MaintenanceNotificationObserver
{
    public function __construct(private CustomerNotificationService $notifications) {}

    public function updated(MaintenanceOrder $maintenanceOrder): void
    {
        if ($maintenanceOrder->wasChanged([
            'company_id', 'customer_id', 'vehicle_id', 'service_id', 'mechanic_id', 'maintenance_type',
            'service_name_snapshot', 'service_description_snapshot', 'service_date', 'current_mileage',
            'cost', 'technical_notes', 'customer_notes', 'status', 'origin', 'is_verified',
            'next_due_date', 'next_due_mileage',
        ])) {
            $this->notifications->maintenanceUpdated($maintenanceOrder);
        }
    }

    public function deleted(MaintenanceOrder $maintenanceOrder): void
    {
        $this->notifications->maintenanceDeleted($maintenanceOrder);
    }
}
