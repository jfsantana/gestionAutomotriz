<?php

namespace App\Http\Controllers;

use App\Domain\Companies\Models\Customer;
use App\Domain\Users\Models\ClientInvitation;
use App\Models\User;
use App\Rules\TurnstileRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class ClientActivationController extends Controller
{
    /**
     * Muestra la pantalla para que el cliente cree su contraseña y active su cuenta.
     */
    public function show(string $token): View|RedirectResponse
    {
        $hashedToken = hash('sha256', $token);

        $invitation = ClientInvitation::with(['customer', 'company', 'user'])
            ->where('token', $hashedToken)
            ->first();

        if (! $invitation || ! $invitation->isValid()) {
            return view('portal.auth.expired_token', [
                'isExpired' => $invitation && $invitation->isExpired(),
            ]);
        }

        return view('portal.auth.activate', compact('invitation', 'token'));
    }

    /**
     * Procesa la creación de la contraseña, activa la cuenta y loguea al cliente.
     */
    public function activate(Request $request, string $token): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'cf-turnstile-response' => [new TurnstileRule],
        ], [
            'cf-turnstile-response.required' => 'Por favor complete la verificación de seguridad (Captcha).',
        ]);

        $hashedToken = hash('sha256', $token);

        $user = DB::transaction(function () use ($request, $hashedToken): ?User {
            $invitation = ClientInvitation::query()
                ->where('token', $hashedToken)
                ->first();

            if (! $invitation) {
                return null;
            }

            // Mantener el mismo orden de bloqueo que al reenviar invitaciones.
            $customer = Customer::query()->lockForUpdate()->find($invitation->customer_id);
            $user = User::query()->lockForUpdate()->find($invitation->user_id);
            $invitation = ClientInvitation::query()->lockForUpdate()->find($invitation->id);

            if (! $invitation) {
                return null;
            }

            $invitation->setRelation('customer', $customer);
            $invitation->setRelation('user', $user);

            if (! $user || ! $invitation->isValid()) {
                return null;
            }

            $user->update([
                'password' => Hash::make($request->password),
                'is_active' => true,
                'account_status' => 'ACTIVE',
                'activated_at' => now(),
            ]);
            $user->markEmailAsVerified();
            $user->forceFill(['email_verification_required' => false])->save();

            $invitation->update(['used_at' => now()]);

            return $user;
        });

        if (! $user) {
            return redirect()->route('login')->withErrors(['username' => 'El enlace de activación ha expirado o ya fue utilizado.']);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $user->customer?->startFleetTrialIfNeeded();

        return redirect()->route('portal.dashboard')->with('success', '¡Bienvenido a AutoBitacora! Tu cuenta ha sido activada correctamente.');
    }
}
