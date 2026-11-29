<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, follow">
    <meta name="theme-color" content="#102338">
    <title>Contáctenos | AutoBitácora</title>
    <link rel="icon" type="image/png" href="{{ asset('images/autobitacoraLogo.png') }}">
    <link rel="stylesheet" href="{{ asset('web/styles.css') }}">
    <link rel="stylesheet" href="{{ asset('web/contact.css') }}">
</head>
<body class="contact-page">
    <a class="skip-link" href="#contact-form">Saltar al formulario</a>
    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="{{ asset('web/') }}" aria-label="AutoBitácora, página informativa">
                <span class="brand-mark" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24"><path d="m5 8 2-4h10l2 4M4 8h16l1 4v6h-3v-3H6v3H3v-6l1-4ZM7 11h.01M17 11h.01"/></svg></span>
                <span>Auto<span class="brand-accent">Bitácora</span><small>GESTIÓN AUTOMOTRIZ</small></span>
            </a>
            <a class="contact-return" href="{{ asset('web/') }}">Volver al sitio <span aria-hidden="true">↗</span></a>
        </div>
    </header>
    <main class="container contact-main">
        <div class="contact-intro">
            <span class="eyebrow">HABLEMOS DE TU OPERACIÓN</span>
            <h1>Tu próximo paso<br>comienza con una conversación.</h1>
            <p>Cuéntanos si necesitas llevar el control de tus vehículos particulares, tu taller o tu flota. Nuestro equipo comercial te ayudará a conocer AutoBitácora.</p>
        </div>
        <div class="contact-grid">
            <aside class="contact-aside" aria-labelledby="contact-benefits-title">
                <span class="eyebrow">ATENCIÓN COMERCIAL</span>
                <h2 id="contact-benefits-title">Una gestión más clara.<br>Un negocio más conectado.</h2>
                <p>Explora cómo organizar tus vehículos, documentar cada servicio y dar continuidad a la atención de tus clientes.</p>
                <ul>
                    <li><strong>Para talleres y concesionarios</strong><span>Conoce las herramientas para tu operación.</span></li>
                    <li><strong>Para particulares y flotas</strong><span>Consulta cómo organizar los servicios de tus vehículos.</span></li>
                    <li><strong>Aliado comercial: Venecode</strong><span>Soluciones tecnológicas y desarrollo de software.</span></li>
                </ul>
                <p class="contact-privacy">Tus datos se utilizan para atender esta consulta. El formulario no crea una cuenta ni suscribe tu correo a envíos automáticos.</p>
            </aside>
            <section class="contact-form-card" aria-labelledby="contact-form-title">
                <h2 id="contact-form-title">Envíanos tu consulta</h2>
                <p class="contact-form-lead">Los campos marcados con * son obligatorios.</p>
                @if (session('status'))
                    <div class="contact-alert contact-success" role="status">{{ session('status') }}</div>
                @endif
                @if ($errors->any())
                    <div class="contact-alert contact-error" role="alert">
                        <strong>No se pudo completar el envío.</strong>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <form id="contact-form" method="POST" action="{{ route('commercial-contact.store') }}">
                    @csrf
                    <div class="contact-fields">
                        <div class="contact-field"><label for="full_name">Nombre y apellido *</label><input id="full_name" name="full_name" type="text" autocomplete="name" value="{{ old('full_name') }}" minlength="2" maxlength="150" required></div>
                        <div class="contact-field"><label for="company_name">Empresa o flota <span>(opcional)</span></label><input id="company_name" name="company_name" type="text" autocomplete="organization" value="{{ old('company_name') }}" minlength="2" maxlength="150"><small>Si eres particular, puedes dejarlo vacío.</small></div>
                        <div class="contact-field"><label for="email">Correo electrónico *</label><input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" maxlength="254" required></div>
                        <div class="contact-field"><label for="phone">Teléfono con código de país *</label><input id="phone" name="phone" type="tel" autocomplete="tel" value="{{ old('phone') }}" maxlength="30" placeholder="Ej. +58 412 1234567" required></div>
                        <div class="contact-field contact-field-wide"><label for="message">Mensaje o requerimiento <span>(opcional)</span></label><textarea id="message" name="message" rows="4" maxlength="2000" placeholder="Cuéntanos qué necesitas para tu negocio.">{{ old('message') }}</textarea><small>Máximo 2.000 caracteres. No se admiten archivos adjuntos.</small></div>
                    </div>
                    <div class="contact-trap" aria-hidden="true"><label for="website">Deja este campo vacío</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off"></div>
                    <div class="contact-verification">
                        <span class="contact-captcha-label">Verificación de seguridad *</span>
                        @if ($captchaConfigured)
                            <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.key') }}" data-size="compact" data-theme="light" data-action="commercial_contact"></div>
                        @else
                            <div class="contact-alert contact-error" role="alert">El formulario no está disponible temporalmente porque falta configurar la verificación de seguridad.</div>
                        @endif
                        <noscript><p class="contact-alert contact-error">Activa JavaScript para completar la verificación de seguridad.</p></noscript>
                        <small>El captcha se valida en el servidor. Se permiten hasta 3 intentos de envío cada 10 minutos.</small>
                    </div>
                    <button class="button contact-submit" type="submit" @disabled(! $captchaConfigured)>Enviar consulta comercial <span aria-hidden="true">↗</span></button>
                </form>
            </section>
        </div>
    </main>
    <footer class="site-footer"><div class="container footer-bottom"><span>© {{ now()->year }} AutoBitácora.</span><a href="{{ asset('web/') }}">Volver a la página informativa</a></div></footer>
    @if ($captchaConfigured)
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
</body>
</html>
