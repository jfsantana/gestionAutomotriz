<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Billing\Models\CompanySubscription;
use App\Domain\Companies\Models\Customer;
use App\Models\User;
use App\Services\CustomerNotificationService;
use App\Services\Notifications\NotificationRecipient;
use App\Services\Notifications\SubscriptionExpiring;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('notifications:subscription-expiry')]
#[Description('Programa avisos de suscripción tres días antes y el día del vencimiento.')]
class SendSubscriptionExpiryNotifications extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(CustomerNotificationService $notifications): int
    {
        $scheduled = 0;
        foreach ([0, 3] as $days) {
            $date = now(CustomerNotificationService::TIMEZONE)->startOfDay()->addDays($days);
            Customer::query()
                ->whereNotNull('fleet_expires_at')
                ->where('fleet_expires_at', '>=', $date->copy()->utc())
                ->where('fleet_expires_at', '<', $date->copy()->addDay()->utc())
                ->when($days !== 0, fn ($query) => $query->where('is_fleet_premium', true))
                ->chunkById(100, function ($customers) use ($notifications, &$scheduled): void {
                    foreach ($customers as $customer) {
                        $expiry = $customer->fleet_expires_at->copy()->timezone(CustomerNotificationService::TIMEZONE);
                        $event = new SubscriptionExpiring(
                            'customer:'.$customer->id.':'.$customer->fleet_expires_at->toDateTimeString(),
                            $customer->full_name, 'Propietario de Flota', $expiry->format('d/m/Y H:i'),
                        );
                        $notifications->forCustomer($customer->id, $event);
                        $scheduled++;
                    }
                });

            CompanySubscription::query()
                ->with(['plan', 'company.currentSubscription', 'company.admins.customer'])
                ->whereIn('status', ['trial', 'active', 'expired'])
                ->whereDate('ends_at', $date->toDateString())
                ->chunkById(100, function ($subscriptions) use ($notifications, &$scheduled): void {
                    foreach ($subscriptions as $subscription) {
                        if ($subscription->company === null
                            || $subscription->company->currentSubscription?->id !== $subscription->id) {
                            continue;
                        }
                        /** @var User $admin */
                        foreach ($subscription->company->admins->where('is_active', true) as $admin) {
                            $event = new SubscriptionExpiring(
                                'company:'.$subscription->id.':'.$subscription->ends_at->toDateString(),
                                $admin->name, $subscription->plan?->name ?? 'Suscripción de taller',
                                $subscription->ends_at->format('d/m/Y'),
                            );
                            if ($notifications->send($event, NotificationRecipient::fromUser($admin))) {
                                $scheduled++;
                            }
                        }
                    }
                });
        }
        $this->info("Solicitudes de aviso: {$scheduled}. Entrega por canales independientes.");

        return self::SUCCESS;
    }
}
