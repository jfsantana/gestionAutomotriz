<?php

declare(strict_types=1);

namespace App\Observers;

use App\Domain\Vehicles\Models\Vehicle;
use App\Services\CustomerNotificationService;

class VehicleNotificationObserver
{
    public function __construct(private CustomerNotificationService $notifications) {}

    public function created(Vehicle $vehicle): void
    {
        $this->notifications->vehicleChanged($vehicle, 'Vehículo registrado');
    }

    /**
     * Handle the Vehicle "updated" event.
     */
    public function updated(Vehicle $vehicle): void
    {
        if ($vehicle->wasChanged([
            'plate', 'vin', 'vehicle_type', 'make', 'model', 'year', 'color', 'current_mileage',
            'fuel_type', 'photo_path', 'notes', 'company_id', 'customer_id', 'customer_status',
        ])) {
            $this->notifications->vehicleChanged($vehicle, 'Vehículo actualizado');
        }
    }

    /**
     * Handle the Vehicle "deleted" event.
     */
    public function deleted(Vehicle $vehicle): void
    {
        $this->notifications->vehicleChanged($vehicle, 'Vehículo eliminado');
    }

    public function restored(Vehicle $vehicle): void
    {
        $this->notifications->vehicleChanged($vehicle, 'Vehículo reactivado');
    }
}
