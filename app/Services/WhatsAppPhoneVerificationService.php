<?php

namespace App\Services;

use App\Domain\Companies\Models\Customer;
use App\Models\User;
use App\Rules\VenezuelanMobilePhone;
use App\Services\Notifications\MetaParameterSanitizer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class WhatsAppPhoneVerificationService
{
    private const CODE_LIFETIME_MINUTES = 5;

    private const MAX_ATTEMPTS = 5;

    private const RESEND_COOLDOWN_SECONDS = 60;

    public function isConfigured(): bool
    {
        foreach (['phone_number_id', 'token', 'api_version', 'authentication_template', 'language'] as $key) {
            $value = config('services.whatsapp.'.$key);
            if (! is_string($value) || trim($value) === '') {
                return false;
            }
        }

        return preg_match('/^[0-9]+$/D', config('services.whatsapp.phone_number_id'))
            && preg_match('/^v[0-9]+\.[0-9]+$/D', config('services.whatsapp.api_version'))
            && config('services.whatsapp.authentication_template') !== 'hello_world';
    }

    public function send(User $user, string $phone): void
    {
        Gate::forUser($user)->authorize('verify-whatsapp-phone');
        $number = VenezuelanMobilePhone::normalize($phone);
        if ($number === null) {
            throw ValidationException::withMessages(['phone' => VenezuelanMobilePhone::MESSAGE]);
        }
        if (! $this->isConfigured()) {
            Log::error('No se envió el OTP: falta configurar una plantilla de autenticación válida de WhatsApp.');
            throw ValidationException::withMessages(['whatsapp' => 'La verificación de WhatsApp aún no está configurada. Contacta al administrador.']);
        }

        DB::transaction(function () use ($user, $number): void {
            $customer = Customer::query()->lockForUpdate()->findOrFail($user->customer_id);
            if ($customer->hasVerifiedWhatsAppPhone() && $customer->whatsapp_verified_phone === $number) {
                throw ValidationException::withMessages(['phone' => 'Este teléfono ya está verificado.']);
            }
            if ($customer->whatsapp_otp_sent_at?->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS)->isFuture()) {
                throw ValidationException::withMessages(['whatsapp' => 'Espera 60 segundos entre solicitudes de código.']);
            }

            do {
                $code = sprintf('%06d', random_int(0, 999999));
            } while ($customer->whatsapp_otp_hash !== null && Hash::check($code, $customer->whatsapp_otp_hash));
            $this->sendAuthenticationCode($number, $code);
            $customer->update(['phone' => $number]);
            $customer->forceFill([
                'whatsapp_otp_phone' => $number,
                'whatsapp_otp_hash' => Hash::make($code),
                'whatsapp_otp_expires_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
                'whatsapp_otp_sent_at' => now(),
                'whatsapp_otp_attempts' => 0,
            ])->save();
        });
    }

    public function verify(User $user, string $code): void
    {
        Gate::forUser($user)->authorize('verify-whatsapp-phone');

        // Los intentos fallidos deben confirmarse antes de devolver el error de validación.
        $error = DB::transaction(function () use ($user, $code): ?string {
            $customer = Customer::query()->lockForUpdate()->findOrFail($user->customer_id);
            if ($customer->whatsapp_otp_hash === null || $customer->whatsapp_otp_expires_at === null) {
                return 'Solicita un nuevo código de verificación.';
            }
            if ($customer->whatsapp_otp_expires_at->lte(now())) {
                $customer->clearWhatsAppOtp();
                $customer->save();

                return 'El código venció. Solicita uno nuevo.';
            }
            if ($customer->whatsapp_otp_attempts >= self::MAX_ATTEMPTS) {
                return 'Alcanzaste el límite de cinco intentos. Solicita un nuevo código.';
            }
            if (VenezuelanMobilePhone::normalize((string) $customer->phone) !== $customer->whatsapp_otp_phone) {
                $customer->clearWhatsAppOtp();
                $customer->save();

                return 'El teléfono cambió. Solicita un código para el número actual.';
            }
            if (! Hash::check($code, $customer->whatsapp_otp_hash)) {
                $customer->increment('whatsapp_otp_attempts');

                return $customer->whatsapp_otp_attempts >= self::MAX_ATTEMPTS
                    ? 'Alcanzaste el límite de cinco intentos. Solicita un nuevo código.'
                    : 'El código no es correcto.';
            }

            $customer->forceFill([
                'whatsapp_phone_verified_at' => now(),
                'whatsapp_verified_phone' => $customer->whatsapp_otp_phone,
            ]);
            $customer->clearWhatsAppOtp();
            $customer->save();

            return null;
        });

        if ($error !== null) {
            throw ValidationException::withMessages(['code' => $error]);
        }
    }

    private function sendAuthenticationCode(string $phone, string $code): void
    {
        $url = 'https://graph.facebook.com/'.config('services.whatsapp.api_version').'/'
            .config('services.whatsapp.phone_number_id').'/messages';

        try {
            $response = $this->cloudApiClient(10)->post($url, [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $phone,
                'type' => 'template',
                'template' => [
                    'name' => config('services.whatsapp.authentication_template'),
                    'language' => ['code' => config('services.whatsapp.language')],
                    'components' => [
                        ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $code]]],
                        ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $code]]],
                    ],
                ],
            ]);
        } catch (ConnectionException $exception) {
            Log::error('No se pudo conectar con WhatsApp para enviar el OTP.', ['exception_class' => $exception::class]);
            throw ValidationException::withMessages(['whatsapp' => 'No se pudo contactar con WhatsApp. Intenta nuevamente más tarde.']);
        }

        $messageId = $response->json('messages.0.id');
        if (! $response->successful() || ! is_string($messageId) || $messageId === '') {
            $errorCode = $response->json('error.code');
            Log::error('WhatsApp rechazó o no confirmó el envío del OTP.', [
                'status' => $response->status(),
                'provider_error_code' => is_int($errorCode) ? $errorCode : null,
            ]);
            throw ValidationException::withMessages(['whatsapp' => 'WhatsApp no confirmó el envío del código. Intenta más tarde o contacta al administrador.']);
        }
    }

    /**
     * @param  list<string>  $parameters
     */
    public function sendNotificationTemplate(string $phone, string $template, string $language, array $parameters): Response
    {
        $number = VenezuelanMobilePhone::normalize($phone);
        $id = config('services.whatsapp.phone_number_id');
        $version = config('services.whatsapp.api_version');
        $token = config('services.whatsapp.token');
        if ($number === null || ! is_string($id) || ! preg_match('/^[0-9]+$/D', $id)
            || ! is_string($version) || ! preg_match('/^v[0-9]+\.[0-9]+$/D', $version)
            || ! is_string($token) || trim($token) === '' || trim($template) === '' || trim($language) === '') {
            throw new InvalidArgumentException('Configuración o destino de WhatsApp inválido.');
        }

        return $this->cloudApiClient(8)->post('https://graph.facebook.com/'.$version.'/'.$id.'/messages', [
            'messaging_product' => 'whatsapp',
            'to' => $number,
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $language],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(
                        fn (string $parameter): array => ['type' => 'text', 'text' => MetaParameterSanitizer::clean($parameter)],
                        $parameters,
                    ),
                ]],
            ],
        ]);
    }

    private function cloudApiClient(int $timeout): PendingRequest
    {
        return Http::withToken(config('services.whatsapp.token'))
            ->acceptJson()->asJson()->connectTimeout(3)->timeout($timeout)
            ->withOptions(['allow_redirects' => false]);
    }
}
