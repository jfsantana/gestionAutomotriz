<?php

declare(strict_types=1);

namespace App\Services;

use App\Domain\Companies\Models\Customer;
use App\Domain\Maintenance\Models\MaintenanceOrder;
use App\Domain\Vehicles\Models\Vehicle;
use App\Jobs\SendCustomerNotification;
use App\Services\Notifications\AccountChanged;
use App\Services\Notifications\MaintenanceChanged;
use App\Services\Notifications\MaintenanceCreated;
use App\Services\Notifications\MaintenanceReminder;
use App\Services\Notifications\NotificationEvent;
use App\Services\Notifications\NotificationRecipient;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Throwable;

class CustomerNotificationService
{
    public const TIMEZONE = 'America/Caracas';

    public function __construct(private WhatsAppPhoneVerificationService $whatsapp) {}

    public function accountChanged(Customer $customer, string $description): void
    {
        $event = new AccountChanged($customer->full_name, $description, now(self::TIMEZONE)->format('d/m/Y H:i'));
        $this->forCustomer($customer->id, $event);
    }

    public function vehicleChanged(Vehicle $vehicle, string $action): void
    {
        $customer = $vehicle->customer;
        if ($customer !== null) {
            $this->accountChanged($customer, $action.': '.$this->vehicleLabel($vehicle));
        }
    }

    public function maintenanceCreated(MaintenanceOrder $order, ?string $previousStatus = null): void
    {
        $order->loadMissing(['customer', 'vehicle', 'company.admins']);
        if ($order->customer === null || $order->vehicle === null) {
            $this->log('maintenance_created', null, 'email', 'error', 'recipient_unavailable');

            return;
        }
        $event = new MaintenanceCreated(
            $order->id, $order->customer->full_name, $this->vehicleLabel($order->vehicle),
            (string) $order->service_name_snapshot, $order->service_date?->format('d/m/Y') ?? '',
            $order->origin === 'customer', $previousStatus,
        );
        $this->forCustomer($order->customer->id, $event, $this->maintenanceCopies($order));
    }

    public function maintenanceUpdated(MaintenanceOrder $order): void
    {
        if ($order->origin === 'workshop' && $order->wasChanged('status')) {
            $this->maintenanceCreated($order, (string) $order->getRawOriginal('status'));

            return;
        }
        $this->maintenanceChanged($order);
    }

    public function maintenanceDeleted(MaintenanceOrder $order): void
    {
        $this->maintenanceChanged($order, deleted: true);
    }

    private function maintenanceChanged(MaintenanceOrder $order, bool $deleted = false): void
    {
        $order->loadMissing(['customer', 'vehicle', 'company.admins']);
        if ($order->customer === null || $order->vehicle === null) {
            $this->log($deleted ? 'maintenance_deleted' : 'maintenance_updated', null, 'email', 'error', 'recipient_unavailable');

            return;
        }
        $event = new MaintenanceChanged(
            $order->customer->full_name, $this->vehicleLabel($order->vehicle),
            (string) $order->service_name_snapshot, $order->service_date?->format('d/m/Y') ?? '', $deleted,
        );
        $this->forCustomer($order->customer->id, $event, $this->maintenanceCopies($order));
    }

    /**
     * @return list<string>
     */
    private function maintenanceCopies(MaintenanceOrder $order): array
    {
        return $order->company?->admins->where('is_active', true)->pluck('email')
            ->filter(fn (?string $email): bool => (bool) filter_var($email, FILTER_VALIDATE_EMAIL))
            ->unique(fn (string $email): string => strtolower($email))
            ->reject(fn (string $email): bool => strcasecmp($email, (string) $order->customer->email) === 0)
            ->values()->all() ?? [];
    }

    public function maintenanceReminder(MaintenanceOrder $order): bool
    {
        $event = new MaintenanceReminder(
            $order->id, $order->customer->full_name, $this->vehicleLabel($order->vehicle),
            (string) $order->service_name_snapshot,
            implode(' / ', array_filter([
                $order->next_due_date?->format('d/m/Y'),
                $order->next_due_mileage !== null ? number_format($order->next_due_mileage, 0, ',', '.').' km' : null,
            ])),
        );

        return $this->send($event, NotificationRecipient::fromCustomer($order->customer));
    }

    /**
     * @param  list<string>  $copies
     */
    public function forCustomer(int $customerId, NotificationEvent $event, array $copies = []): void
    {
        DB::afterCommit(function () use ($customerId, $event, $copies): void {
            try {
                $customer = Customer::query()->findOrFail($customerId);
                $this->send($event, NotificationRecipient::fromCustomer($customer, $copies));
            } catch (Throwable) {
                $this->log($event->name(), null, 'email', 'error', 'dispatch_failed');
            }
        });
    }

    public function send(NotificationEvent $event, NotificationRecipient $recipient): bool
    {
        $accepted = true;
        DB::afterCommit(function () use ($event, $recipient, &$accepted): void {
            $accepted = $this->enqueue($event, $recipient);
        });

        return $accepted;
    }

    private function enqueue(NotificationEvent $event, NotificationRecipient $recipient): bool
    {
        $accepted = false;
        $channels = ['email'];
        if ($recipient->verifiedPhone !== null && $event->templateKey() !== null) {
            $channels[] = 'whatsapp';
        }
        foreach ($channels as $channel) {
            $key = $this->dailyKey('queued', $event, $recipient, $channel);
            $claimed = false;
            try {
                if ($key !== null) {
                    $claimed = Cache::store('database')->add($key, true, now(self::TIMEZONE)->endOfDay()->addDays(2));
                    if (! $claimed) {
                        continue;
                    }
                }
                Bus::dispatch(new SendCustomerNotification($event, $recipient, $channel));
                $accepted = true;
            } catch (Throwable) {
                if ($claimed) {
                    try {
                        Cache::store('database')->forget($key);
                    } catch (Throwable) {
                        $this->log($event->name(), $recipient->userId, $channel, 'error', 'deduplication_failed');
                    }
                }
                $this->log($event->name(), $recipient->userId, $channel, 'error', 'queue_failed');
            }
        }

        if ($accepted && $event instanceof MaintenanceReminder) {
            try {
                MaintenanceOrder::query()->whereKey($event->orderId)->update(['reminder_sent_at' => now()]);
            } catch (Throwable) {
                $this->log($event->name(), $recipient->userId, 'email', 'error', 'tracking_failed');
            }
        }

        return $accepted;
    }

    public function deliver(NotificationEvent $event, NotificationRecipient $recipient, string $channel): void
    {
        try {
            if ($channel === 'whatsapp') {
                $customer = $recipient->customerId === null ? null : Customer::query()->find($recipient->customerId);
                if ($customer === null || ! $customer->hasVerifiedWhatsAppPhone()
                    || $customer->whatsapp_verified_phone !== $recipient->verifiedPhone) {
                    return;
                }
            }

            $key = $this->dailyKey('attempted', $event, $recipient, $channel);
            if ($key !== null && ! Cache::store('database')->add($key, true, now(self::TIMEZONE)->endOfDay()->addDays(2))) {
                return;
            }
            if ($channel === 'email') {
                if (! filter_var($recipient->email, FILTER_VALIDATE_EMAIL)) {
                    throw new InvalidArgumentException('Email de destino inválido.');
                }
                Mail::to($recipient->email)->cc($recipient->copies)->send($event->mail());
            } elseif ($channel === 'whatsapp') {
                $template = config('services.whatsapp.templates.'.$event->templateKey());
                $language = config('services.whatsapp.notification_language', 'es_MX');
                if (! is_string($template) || ! is_string($language)) {
                    throw new InvalidArgumentException('Plantilla de notificación no configurada.');
                }
                $response = $this->whatsapp->sendNotificationTemplate(
                    $recipient->verifiedPhone, $template, $language, $event->parameters(),
                );
                $messageId = $response->json('messages.0.id');
                if (! $response->successful() || ! is_string($messageId) || $messageId === '') {
                    $code = $response->json('error.code');
                    $this->log($event->name(), $recipient->userId, $channel, 'error',
                        is_int($code) ? $code : 'http_'.$response->status());

                    return;
                }
            } else {
                throw new InvalidArgumentException('Canal desconocido.');
            }
            $this->log($event->name(), $recipient->userId, $channel, 'success');
        } catch (Throwable) {
            $this->log($event->name(), $recipient->userId, $channel, 'error', 'delivery_failed');
        }
    }

    private function vehicleLabel(Vehicle $vehicle): string
    {
        return trim($vehicle->make.' '.$vehicle->model.' ('.$vehicle->plate.')');
    }

    private function dailyKey(string $phase, NotificationEvent $event, NotificationRecipient $recipient, string $channel): ?string
    {
        $identity = $event->idempotencyKey();

        return $identity === null ? null : 'customer-notification:'.hash('sha256',
            implode('|', [$phase, $identity, $recipient->identity(), $channel, now(self::TIMEZONE)->toDateString()]));
    }

    private function log(string $event, ?int $userId, string $channel, string $status, string|int|null $errorCode = null): void
    {
        $context = ['event' => $event, 'user_id' => $userId, 'channel' => $channel, 'status' => $status];
        if ($errorCode !== null) {
            $context['error_code'] = $errorCode;
        }
        if ($status === 'error') {
            Log::error('Customer notification', $context);
        } else {
            Log::info('Customer notification', $context);
        }
    }
}
