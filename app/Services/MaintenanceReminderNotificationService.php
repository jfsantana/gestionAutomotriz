<?php

namespace App\Services;

use App\Domain\Maintenance\Models\MaintenanceOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MaintenanceReminderNotificationService
{
    public const TIMEZONE = 'America/Caracas';

    public const ALREADY_SENT = 'Ya se solicitó un recordatorio hoy. Podrás solicitarlo de nuevo mañana (hora de Caracas).';

    public const DELIVERY_ERROR = 'No se pudo programar el recordatorio. Revisa las colas de notificaciones.';

    public function __construct(private CustomerNotificationService $notifications) {}

    public function unavailableReason(MaintenanceOrder $order): ?string
    {
        $order->loadMissing(['customer', 'vehicle', 'company.currentSubscription']);

        if ($order->status !== 'completed' || $order->origin !== 'workshop'
            || (! $order->next_due_date && ! $order->next_due_mileage)) {
            return 'Solo se pueden recordar mantenimientos del taller completados con un próximo vencimiento.';
        }

        if (! $order->company || ! $order->customer || ! $order->vehicle
            || (int) $order->customer->company_id !== (int) $order->company_id
            || (int) $order->vehicle->company_id !== (int) $order->company_id
            || (int) $order->vehicle->customer_id !== (int) $order->customer_id
            || $order->vehicle->customer_status !== 'ACTIVE') {
            return 'Revisa la empresa, el cliente y el vehículo: deben estar disponibles y pertenecer al mismo taller y propietario.';
        }

        $subscription = $order->company->currentSubscription;
        if ($order->company->status === 'suspended'
            || ($subscription ? ! $subscription->isOperable() : ! in_array($order->company->status, ['active', 'trial'], true))) {
            return 'La empresa no tiene una suscripción operativa para enviar recordatorios.';
        }

        return null;
    }

    public function wasSentToday(MaintenanceOrder $order): bool
    {
        return $order->reminder_sent_at?->copy()->timezone(self::TIMEZONE)->toDateString()
            === now(self::TIMEZONE)->toDateString();
    }

    public function send(MaintenanceOrder $order, bool $automatic = false): bool
    {
        $eligible = DB::transaction(function () use ($order, $automatic): ?MaintenanceOrder {
            // El bloqueo de la orden serializa los envíos manuales y automáticos.
            $order = MaintenanceOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($reason = $this->unavailableReason($order)) {
                throw ValidationException::withMessages(['reminder' => $reason]);
            }

            if ($this->wasSentToday($order)) {
                return null;
            }

            if ($automatic && $order->next_due_date?->toDateString() !== now(self::TIMEZONE)->addDays(2)->toDateString()) {
                return null;
            }

            return $order;
        });

        if ($eligible === null) {
            return false;
        }

        $accepted = $this->notifications->maintenanceReminder($eligible);
        if (! $accepted && ! $this->wasSentToday($eligible->refresh())) {
            throw ValidationException::withMessages(['reminder' => self::DELIVERY_ERROR]);
        }

        return $accepted;
    }
}
