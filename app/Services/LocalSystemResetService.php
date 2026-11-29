<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;

class LocalSystemResetService
{
    private const TABLES = [
        'maintenance_order_photos' => 'Fotos de mantenimientos',
        'maintenance_orders' => 'Mantenimientos y recordatorios',
        'vehicle_transfers' => 'Solicitudes de transferencia de vehículos',
        'client_invitations' => 'Invitaciones de acceso al portal',
        'workshop_association_invitations' => 'Invitaciones de asociación a talleres',
        'customer_workshop_relationships' => 'Historial de asociaciones a talleres',
        'pagos_clientes' => 'Pagos y solicitudes de clientes',
        'company_payment_requests' => 'Pagos y solicitudes de talleres',
        'company_subscription_logs' => 'Historial de suscripciones de talleres',
        'company_subscriptions' => 'Suscripciones asignadas a talleres',
        'services' => 'Servicios',
        'vehicles' => 'Vehículos',
        'users' => 'Usuarios excepto jsantana',
        'customers' => 'Clientes',
        'companies' => 'Empresas y talleres',
        'password_reset_tokens' => 'Enlaces de recuperación de contraseña',
        'sessions' => 'Sesiones',
        'jobs' => 'Trabajos pendientes',
        'job_batches' => 'Lotes de trabajos',
        'failed_jobs' => 'Trabajos fallidos',
    ];

    /**
     * @return array<string, int>
     */
    public function summary(User $user): array
    {
        Gate::forUser($user)->authorize('reset-local-system');
        $summary = [];

        foreach ($this->tables() as $table => $label) {
            $summary[$label] = $this->tableQuery($table, $user)->count();
        }

        return $summary;
    }

    /**
     * @return list<string>
     */
    public function reset(User $user): array
    {
        Gate::forUser($user)->authorize('reset-local-system');

        [$files, $deleted] = DB::transaction(function () use ($user): array {
            $keeper = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::forUser($keeper)->authorize('reset-local-system');
            $files = $this->associatedFiles();

            // Evita que un borrado en cascada elimine la cuenta que debe conservarse.
            DB::table('users')->where('id', $keeper->id)->update([
                'company_id' => null,
                'customer_id' => null,
            ]);

            $deleted = [];
            foreach ($this->tables() as $table => $label) {
                $deleted[$label] = $this->tableQuery($table, $keeper)->delete();
            }

            return [$files, $deleted];
        });

        Log::notice('Se reiniciaron los datos operativos del entorno local.', [
            'performed_by' => $user->id,
            'deleted' => $deleted,
        ]);

        // Los archivos no se tocan si falla o se revierte la transacción.
        $failedFiles = [];
        foreach ($files as $path) {
            try {
                if (! Storage::disk('public')->delete($path)) {
                    $failedFiles[] = $path;
                    Log::error('No se pudo eliminar un archivo asociado durante el reinicio local.', ['path' => $path]);
                }
            } catch (FilesystemException $exception) {
                $failedFiles[] = $path;
                Log::error('Falló el almacenamiento al eliminar un archivo asociado al reinicio local.', [
                    'path' => $path,
                    'exception_class' => $exception::class,
                ]);
            }
        }

        return $failedFiles;
    }

    private function tableQuery(string $table, User $user): Builder
    {
        $query = DB::table($table);

        if ($table === 'users') {
            $query->where('id', '!=', $user->id);
        }

        return $query;
    }

    /**
     * @return array<string, string>
     */
    private function tables(): array
    {
        $tables = self::TABLES;

        // Esta tabla existe en instalaciones antiguas, pero no en las migraciones actuales.
        if (! Schema::hasTable('vehicle_transfers')) {
            unset($tables['vehicle_transfers']);
        }

        return $tables;
    }

    /**
     * @return list<string>
     */
    private function associatedFiles(): array
    {
        $files = [];

        foreach ([
            ['vehicles', 'photo_path', 'vehicles'],
            ['maintenance_order_photos', 'file_path', 'maintenance_photos'],
            ['companies', 'logo_path', 'company_logos'],
        ] as [$table, $column, $directory]) {
            foreach (DB::table($table)->whereNotNull($column)->pluck($column) as $path) {
                if (! str_starts_with($path, $directory.'/')
                    || str_contains($path, '\\') || str_contains($path, ':') || str_contains($path, "\0")
                    || array_intersect(explode('/', $path), ['', '.', '..']) !== []) {
                    Log::error('Se bloqueó el reinicio local por una ruta de archivo fuera del alcance permitido.', [
                        'table' => $table,
                        'column' => $column,
                    ]);

                    throw ValidationException::withMessages([
                        'reset' => 'Un archivo asociado tiene una ruta no permitida. No se borraron datos. Revisa los registros del servidor.',
                    ]);
                }

                $files[] = $path;
            }
        }

        return array_values(array_unique($files));
    }
}
