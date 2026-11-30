<?php

namespace App\Http\Controllers;

use App\Domain\Companies\Models\Customer;
use App\Domain\Users\Models\ClientInvitation;
use App\Mail\ClientPortalInvitationMail;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class CustomerInvitationController extends Controller
{
    /**
     * Envía o reenvía la invitación al portal del cliente por correo electrónico.
     */
    public function send(Request $request, Customer $customer): RedirectResponse
    {
        $currentUser = $request->user();

        if ($currentUser->role === 'company_admin' && (int) $customer->company_id !== (int) $currentUser->company_id) {
            abort(403, 'No tienes autorización sobre los clientes de otra empresa.');
        }

        if (empty($customer->email)) {
            return back()->with('error', 'El cliente no tiene un correo electrónico registrado. Por favor, edita sus datos y agrega un email válido antes de invitarlo.');
        }

        [$customer, $user, $plainToken] = DB::transaction(function () use ($customer, $currentUser): array {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if ($currentUser->role === 'company_admin' && (int) $customer->company_id !== (int) $currentUser->company_id) {
                abort(403, 'No tienes autorización sobre los clientes de otra empresa.');
            }

            if (empty($customer->email)) {
                throw ValidationException::withMessages([
                    'email' => 'El cliente no tiene un correo electrónico registrado.',
                ]);
            }

            // 1. Obtener o crear el usuario con rol customer
            $user = User::where('customer_id', $customer->id)->where('role', 'customer')->lockForUpdate()->first();
            if ($user && ! $user->canActivateClientPortal($customer)) {
                throw ValidationException::withMessages([
                    'email' => 'Solo se puede invitar una cuenta pendiente de activación cuyo correo coincida con el cliente. Las cuentas existentes deben usar la recuperación de contraseña.',
                ]);
            }
            if (User::where('email', $customer->email)->when($user, fn ($query) => $query->whereKeyNot($user->id))->exists()
                || ($user && (int) $user->company_id !== (int) $customer->company_id)) {
                throw ValidationException::withMessages([
                    'email' => 'No se puede habilitar el portal con este correo sin reasignar una cuenta existente. Revisa los datos del cliente.',
                ]);
            }

            if (! $user) {
                $baseUsername = Str::slug($customer->full_name);
                $username = $baseUsername ?: 'cliente';
                $counter = 1;
                while (User::where('username', $username)->exists()) {
                    $username = "{$baseUsername}_{$counter}";
                    $counter++;
                }

                $user = User::create([
                    'name' => $customer->full_name,
                    'username' => $username,
                    'email' => $customer->email,
                    'role' => 'customer',
                    'company_id' => $customer->company_id,
                    'customer_id' => $customer->id,
                    'is_active' => false,
                    'account_status' => 'INVITED',
                    'password' => Hash::make(Str::random(32)),
                ]);
            }

            // 2. Invalidar invitaciones previas sin usar
            ClientInvitation::where('customer_id', $customer->id)
                ->whereNull('used_at')
                ->delete();

            // 3. Generar token único válido por 48 horas
            $plainToken = Str::random(48);
            $hashedToken = hash('sha256', $plainToken);

            ClientInvitation::create([
                'user_id' => $user->id,
                'customer_id' => $customer->id,
                'company_id' => $customer->company_id,
                'token' => $hashedToken,
                'expires_at' => now()->addHours(48),
                'created_by' => $currentUser->id,
            ]);

            return [$customer, $user, $plainToken];
        });

        $company = $customer->company;

        // 4. Enviar correo SMTP
        try {
            Mail::to($user->email)->send(new ClientPortalInvitationMail($customer, $company, $plainToken));
        } catch (TransportExceptionInterface $exception) {
            Log::error('No se pudo enviar el correo de invitación al portal del cliente.', [
                'customer_id' => $customer->id,
                'user_id' => $user->id,
                'exception_class' => $exception::class,
            ]);

            return back()->with(
                'error',
                "La invitación quedó registrada para {$customer->email}, pero no se pudo enviar el correo. Revisa la configuración de correo o reenvía la invitación más tarde."
            );
        }

        return back()->with('success', "Invitación enviada exitosamente a {$customer->email}. El cliente tiene 48 horas para activar su cuenta.");
    }
}
