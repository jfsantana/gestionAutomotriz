<?php

namespace App\Console\Commands;

use App\Domain\Companies\Models\Customer;
use App\Domain\Vehicles\Models\Vehicle;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

#[Signature('customers:suspend-incomplete-registrations')]
#[Description('Suspende nuevos autorregistros gratuitos sin vehículo después de 72 horas.')]
class SuspendIncompleteCustomerRegistrations extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $suspendedCount = 0;

        User::query()
            ->where('role', 'customer')
            ->where('is_active', true)
            ->where('account_status', 'ACTIVE')
            ->where('vehicle_registration_due_at', '<=', now())
            ->chunkById(100, function (Collection $users) use (&$suspendedCount): void {
                foreach ($users as $candidate) {
                    DB::transaction(function () use ($candidate, &$suspendedCount): void {
                        // El alta de vehículos en el portal también bloquea primero al cliente.
                        $customer = Customer::query()->lockForUpdate()->find($candidate->customer_id);
                        $user = User::query()->lockForUpdate()->findOrFail($candidate->id);

                        if (! $customer) {
                            Log::warning('No se pudo evaluar el autorregistro porque falta el cliente asociado.', [
                                'user_id' => $user->id,
                                'customer_id' => $user->customer_id,
                            ]);

                            return;
                        }

                        if ($user->customer_id !== $customer->id || $user->role !== 'customer'
                            || ! $user->is_active || $user->account_status !== 'ACTIVE'
                            || $user->vehicle_registration_due_at === null
                            || $user->vehicle_registration_due_at->isFuture()) {
                            return;
                        }

                        if ($customer->company_id !== null || $user->company_id !== null
                            || $customer->workshopRelationships()->exists()
                            || $customer->is_fleet_premium
                            || $customer->payments()->withTrashed()->exists()
                            || Vehicle::withTrashed()->where('customer_id', $customer->id)->exists()) {
                            $user->update(['vehicle_registration_due_at' => null]);

                            return;
                        }

                        $user->update([
                            'is_active' => false,
                            'account_status' => 'INCOMPLETE',
                            'remember_token' => null,
                            'vehicle_registration_due_at' => null,
                        ]);
                        $suspendedCount++;

                        Log::notice('Autorregistro suspendido por no registrar un vehículo dentro de 72 horas.', [
                            'user_id' => $user->id,
                            'customer_id' => $customer->id,
                        ]);
                    });
                }
            });

        $this->info("Se suspendieron {$suspendedCount} cuentas incompletas. No se eliminaron datos.");

        return Command::SUCCESS;
    }
}
