@extends('portal.layouts.client')

@section('title', 'Verificar WhatsApp')

@section('content')
<div class="pb-3 mb-4 border-bottom">
    <x-page-heading section="account" class="h4 mb-2 fw-bold">Verificar WhatsApp</x-page-heading>
    <p class="text-muted mb-0">Confirma que el número te pertenece. Puedes usar el portal sin verificarlo; WhatsApp permanecerá deshabilitado hasta confirmar el código.</p>
</div>

@if($errors->any())
    <div class="alert alert-danger" role="alert">
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if($customer->hasVerifiedWhatsAppPhone())
    <div class="alert alert-success" role="status">
        WhatsApp verificado: <strong>{{ $customer->whatsapp_verified_phone }}</strong>.
    </div>
    <p>Si cambias tu número en <a href="{{ route('portal.account') }}">Mi Cuenta y Clave</a>, tendrás que verificarlo nuevamente.</p>
@else
    @if(! $configured)
        <div class="alert alert-info" role="status">
            El envío está pendiente de configuración por el administrador: se necesita una plantilla de autenticación aprobada por Meta. No se enviará ningún código hasta entonces.
        </div>
    @endif

    <div class="row g-4">
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body p-4">
                    <h2 class="h6 fw-bold mb-3">1. Solicitar código</h2>
                    <form method="POST" action="{{ route('portal.whatsapp.send') }}">
                        @csrf
                        <div class="mb-3">
                            <label for="phone" class="form-label">Tu celular en Venezuela</label>
                            <x-venezuelan-mobile-input :value="old('phone', $customer->phone)" required />
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="consent" name="consent" value="1" required @checked(old('consent'))>
                            <label class="form-check-label" for="consent">Autorizo recibir un código por WhatsApp para verificar este número.</label>
                        </div>
                        <button type="submit" class="btn btn-primary w-100" @disabled(! $configured)>Enviar / reenviar código</button>
                        <p class="small text-muted mt-3 mb-0">Espera 60 segundos entre envíos. Máximo tres solicitudes cada diez minutos. Cada envío aceptado reemplaza el código anterior.</p>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body p-4">
                    <h2 class="h6 fw-bold mb-3">2. Confirmar código</h2>
                    @if($customer->whatsapp_otp_expires_at?->isFuture() && $customer->whatsapp_otp_hash && $customer->whatsapp_otp_attempts < 5)
                        <p class="small">Introduce el código enviado a <strong>{{ $customer->whatsapp_otp_phone }}</strong>.</p>
                        <form method="POST" action="{{ route('portal.whatsapp.verify') }}">
                            @csrf
                            <label for="code" class="form-label">Código de seis dígitos</label>
                            <input type="text" id="code" name="code" class="form-control mb-3" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required aria-describedby="code-help">
                            <p class="small text-muted" id="code-help">Vence cinco minutos después del envío. Tienes un máximo de cinco intentos.</p>
                            <button type="submit" class="btn btn-success w-100">Confirmar número</button>
                        </form>
                    @else
                        <p class="text-muted mb-0">Solicita un código nuevo para verificar tu número. Si el anterior venció o agotaste los intentos, debes reenviarlo.</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endif
@endsection
