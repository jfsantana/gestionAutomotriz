<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\CommercialContactMail;
use App\Rules\TurnstileRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class CommercialContactController extends Controller
{
    public function create(): View
    {
        return view('commercial-contact', [
            'captchaConfigured' => filled(config('services.turnstile.key')) && filled(config('services.turnstile.secret')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['bail', 'required', 'string', 'min:2', 'max:150', 'not_regex:/[\r\n\x00]/'],
            'company_name' => ['bail', 'nullable', 'string', 'min:2', 'max:150', 'not_regex:/[\r\n\x00]/'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email', 'not_regex:/[\r\n\x00]/'],
            'phone' => ['bail', 'required', 'string', 'regex:/\A[+0-9(). -]{7,30}\z/'],
            'message' => ['nullable', 'string', 'max:2000', 'not_regex:/\x00/'],
            'website' => ['nullable', 'string', 'max:0'],
            'cf-turnstile-response' => ['bail', 'required', 'string', 'max:2048'],
        ], [
            'cf-turnstile-response.required' => 'Completa la verificación de seguridad antes de enviar.',
            'website.max' => 'No se pudo validar la solicitud. Recarga la página e intenta nuevamente.',
            'phone.regex' => 'Introduce un teléfono válido, incluyendo su código de país.',
        ], [
            'full_name' => 'nombre y apellido',
            'company_name' => 'nombre de la empresa',
            'email' => 'correo electrónico',
            'phone' => 'teléfono',
            'message' => 'mensaje',
        ]);

        $request->validate([
            'cf-turnstile-response' => [new TurnstileRule(requireConfigured: true)],
        ]);

        $recipient = config('services.commercial_contact.email');
        if (! is_string($recipient) || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            Log::error('Commercial contact unavailable', ['error_code' => 'invalid_recipient']);

            return $this->failed($request);
        }
        if (config('mail.default') === 'log') {
            Log::error('Commercial contact unavailable', ['error_code' => 'mail_log_only']);

            return $this->failed($request);
        }

        try {
            Mail::to($recipient)->send(new CommercialContactMail(
                $data['full_name'], $data['company_name'] ?? null, $data['email'], $data['phone'], $data['message'] ?? null,
            ));
        } catch (TransportExceptionInterface) {
            Log::error('Commercial contact delivery failed', ['error_code' => 'smtp_failed']);

            return $this->failed($request);
        }

        return redirect()->route('commercial-contact.create')
            ->with('status', 'Tu solicitud fue enviada al equipo comercial. Gracias por contactar a AutoBitácora.');
    }

    private function failed(Request $request): RedirectResponse
    {
        return redirect()->route('commercial-contact.create')
            ->withErrors(['contact' => 'No se pudo enviar tu solicitud. Intenta nuevamente más tarde.'])
            ->withInput($request->only(['full_name', 'company_name', 'email', 'phone', 'message']));
    }
}
