<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Translation\PotentiallyTranslatedString;

class TurnstileRule implements ValidationRule
{
    public function __construct(private bool $requireConfigured = false) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $secretKey = config('services.turnstile.secret');
        $siteKey = config('services.turnstile.key');

        if ($this->requireConfigured
            && (blank($secretKey) || blank($siteKey)
                || preg_match('/^[123]x0{6}/', $secretKey)
                || preg_match('/^[123]x0{6}/', $siteKey))) {
            Log::error('El autorregistro está bloqueado porque Turnstile no tiene claves válidas configuradas.');
            $fail('El registro no está disponible temporalmente. Contacta a AutoBitácora.');

            return;
        }

        if (empty($secretKey)) {
            return;
        }

        if (empty($value)) {
            $fail('Por favor complete la verificación de seguridad (Captcha).');

            return;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(3)
                ->timeout(10)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => $secretKey,
                    'response' => $value,
                    'remoteip' => request()->ip(),
                ]);

            if (! $response->successful() || ! ($response->json('success') === true)) {
                Log::warning('Turnstile falló verificación:', [
                    'status' => $response->status(),
                ]);
                $fail('La verificación de seguridad ha fallado. Intenta nuevamente.');
            }
        } catch (ConnectionException $exception) {
            Log::error('No se pudo conectar con Cloudflare Turnstile.', [
                'exception_class' => $exception::class,
            ]);
            $fail('No se pudo completar la verificación de seguridad. Intenta nuevamente más tarde.');
        }
    }
}
