<?php

namespace App\Http\Controllers;

use App\Domain\Companies\Models\Customer;
use App\Models\User;
use App\Rules\TurnstileRule;
use App\Rules\VenezuelanMobilePhone;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class CustomerSelfRegistrationController extends Controller
{
    public function create(): View
    {
        return view('auth.customer-register');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email', Rule::unique('customers', 'email')],
            'phone' => ['nullable', 'string', 'max:50', new VenezuelanMobilePhone],
            'customer_type' => ['required', Rule::in(['individual', 'fleet_owner'])],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'cf-turnstile-response' => ['bail', 'required', 'string', new TurnstileRule(requireConfigured: true)],
        ], [
            'cf-turnstile-response.required' => 'Por favor completa la verificación de seguridad (Captcha).',
        ]);

        $user = DB::transaction(function () use ($data): User {
            $customer = Customer::create([
                'company_id' => null,
                'full_name' => $data['full_name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'customer_type' => $data['customer_type'],
                'fleet_trial_started_at' => now(),
            ]);

            $emailName = mb_strstr($data['email'], '@', true);
            $baseUsername = Str::slug($emailName ?: $data['full_name'], '_') ?: 'cliente';
            $username = $baseUsername;
            $suffix = 1;
            while (User::query()->where('username', $username)->exists()) {
                $username = $baseUsername.'_'.$suffix;
                $suffix++;
            }

            return User::create([
                'name' => $data['full_name'],
                'username' => $username,
                'email' => mb_strtolower($data['email']),
                'password' => $data['password'],
                'role' => 'customer',
                'company_id' => null,
                'customer_id' => $customer->id,
                'is_active' => true,
                'account_status' => 'ACTIVE',
                'activated_at' => now(),
                'email_verification_required' => true,
                'vehicle_registration_due_at' => now()->addHours(72),
            ]);
        });

        if (config('mail.default') === 'log') {
            Log::warning('No se envió el correo de verificación porque el transporte de correo solo registra mensajes.', [
                'user_id' => $user->id,
            ]);

            Auth::login($user);

            return redirect()->route('verification.notice')->withErrors([
                'email' => 'Tu cuenta se creó, pero el servidor solo registra los correos y no los envía. Contacta al administrador para configurar el envío.',
            ]);
        }

        try {
            event(new Registered($user));
        } catch (TransportExceptionInterface $exception) {
            Log::error('No se pudo enviar el correo de verificación al registrar al cliente.', [
                'user_id' => $user->id,
                'exception' => $exception,
            ]);

            Auth::login($user);

            return redirect()->route('verification.notice')->withErrors([
                'email' => 'Tu cuenta se creó, pero no se pudo enviar el correo de verificación. Intenta reenviarlo en unos minutos; si el problema continúa, contacta al administrador.',
            ]);
        }

        Auth::login($user);

        return redirect()->route('verification.notice')
            ->with('status', 'Te enviamos un correo para verificar tu dirección antes de usar el portal.');
    }
}
