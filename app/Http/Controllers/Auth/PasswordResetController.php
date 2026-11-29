<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PasswordResetController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        $data['email'] = mb_strtolower($data['email']);

        if (config('mail.default') === 'log') {
            Log::warning('Password recovery email unavailable', ['error_code' => 'mail_log_only']);

            return back()->withErrors(['email' => 'El servidor no está configurado para enviar correos. Contacta al administrador.'])
                ->onlyInput('email');
        }

        try {
            $status = Password::sendResetLink($data);
        } catch (TransportExceptionInterface) {
            Log::error('Password recovery email failed', ['error_code' => 'smtp_failed']);

            return back()->withErrors(['email' => 'No se pudo enviar el correo de recuperación. Intenta nuevamente en unos minutos.'])
                ->onlyInput('email');
        }

        if (! in_array($status, [Password::ResetLinkSent, Password::InvalidUser, Password::ResetThrottled], true)) {
            Log::error('Password recovery request failed', ['error_code' => $status]);

            return back()->withErrors(['email' => 'No se pudo solicitar la recuperación de contraseña. Intenta nuevamente.'])
                ->onlyInput('email');
        }

        return back()->with('status', 'Si el correo está registrado, recibirás un enlace para restablecer tu contraseña.')
            ->onlyInput('email');
    }

    public function edit(Request $request, string $token): View
    {
        $data = $request->validate(['email' => ['nullable', 'string', 'email', 'max:255']]);

        return view('auth.reset-password', ['token' => $token, 'email' => $data['email'] ?? '']);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['bail', 'required', 'string', 'min:8', 'confirmed', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && config('hashing.driver') === 'bcrypt' && (strlen($value) > 72 || str_contains($value, "\0"))) {
                    $fail('La contraseña supera el tamaño permitido o contiene caracteres no admitidos.');
                }
            }],
        ]);
        $data['email'] = mb_strtolower($data['email']);

        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password' => Hash::make($password)])
                ->setRememberToken(Str::random(60));
            $user->save();
            event(new PasswordReset($user));
        });

        return $status === Password::PasswordReset
            ? redirect()->route('login')->with('status', 'Tu contraseña fue restablecida correctamente.')
            : back()->withErrors(['email' => 'El enlace de recuperación no es válido o ha vencido. Solicita uno nuevo.'])->onlyInput('email');
    }
}
