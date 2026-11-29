<?php

namespace App\Services;

use App\Domain\Maintenance\Models\MaintenanceOrder;

class MaintenanceOrderNotificationService
{
    public function __construct(private CustomerNotificationService $notifications) {}

    /**
     * Devuelve una advertencia cuando no se pudo notificar a todos los destinatarios.
     */
    public function send(MaintenanceOrder $order, ?string $previousStatus = null): ?string
    {
        if ($order->origin === 'customer' && $previousStatus !== null) {
            return null;
        }

        $order->loadMissing(['customer', 'vehicle', 'company']);

        $this->notifications->maintenanceCreated($order, $previousStatus);

        return $this->warning($order);
    }

    public function warning(MaintenanceOrder $order): ?string
    {
        $order->loadMissing(['customer', 'vehicle', 'company']);

        if (! $order->customer || ! filter_var($order->customer->email, FILTER_VALIDATE_EMAIL)) {
            return 'El mantenimiento quedó guardado, pero no se envió el correo porque el propietario no tiene un email válido. Actualiza los datos del cliente.';
        }

        if ((! $order->company && $order->origin !== 'customer') || ! $order->vehicle) {
            return 'El mantenimiento quedó guardado, pero no se pudo enviar la notificación. Revisa la empresa y el vehículo asociados.';
        }

        $adminEmails = $order->company?->admins()
            ->where('is_active', true)
            ->pluck('email')
            ->filter(fn (?string $email): bool => (bool) filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique(fn (string $email): string => strtolower($email));

        if ($adminEmails !== null && $adminEmails->isEmpty()) {
            return 'La notificación quedó programada para el propietario, pero sin copia: la empresa no tiene un administrador activo con email válido.';
        }

        return null;
    }
}
