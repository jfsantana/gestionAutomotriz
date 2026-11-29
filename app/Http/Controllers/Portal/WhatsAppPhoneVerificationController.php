<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\SendWhatsAppOtpRequest;
use App\Http\Requests\Portal\VerifyWhatsAppOtpRequest;
use App\Services\WhatsAppPhoneVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class WhatsAppPhoneVerificationController extends Controller
{
    public function show(Request $request, WhatsAppPhoneVerificationService $verification): View
    {
        Gate::authorize('verify-whatsapp-phone');
        $customer = $request->user()->customer;
        abort_unless($customer, 404, 'No se encontró la ficha del cliente asociada a tu cuenta.');

        return view('portal.account.whatsapp', [
            'customer' => $customer,
            'configured' => $verification->isConfigured(),
        ]);
    }

    public function send(SendWhatsAppOtpRequest $request, WhatsAppPhoneVerificationService $verification): RedirectResponse
    {
        $verification->send($request->user(), $request->validated('phone'));

        return redirect()->route('portal.whatsapp.show')->with('success', 'WhatsApp aceptó el envío del código. Introduce los seis dígitos cuando lo recibas; vence en cinco minutos.');
    }

    public function verify(VerifyWhatsAppOtpRequest $request, WhatsAppPhoneVerificationService $verification): RedirectResponse
    {
        $verification->verify($request->user(), $request->validated('code'));

        return redirect()->route('portal.whatsapp.show')->with('success', 'Tu número de WhatsApp quedó verificado correctamente.');
    }
}
