<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $heading }}</title></head>
<body style="background-color: #f1f5f9; color: #334155; font-family: Arial, Helvetica, sans-serif; padding: 24px; line-height: 1.6;">
    <div style="max-width: 600px; margin: auto; background-color: #ffffff; border-radius: 12px; padding: 24px;">
        <p style="color: #1d4ed8; font-weight: bold;">AutoBitácora</p>
        <h1 style="font-size: 22px;">{{ $heading }}</h1>
        <p>Hola, <strong>{{ $customerName }}</strong>.</p>
        @foreach($details as $label => $value)
            <p><strong>{{ $label }}:</strong> {{ $value }}</p>
        @endforeach
        <p>Consulta tu información en <a href="{{ route('dashboard') }}">AutoBitácora</a>.</p>
        <p style="font-size: 12px; color: #64748b;">Recibes este aviso por la actividad de tu cuenta o la vigencia de tu suscripción.</p>
    </div>
</body>
</html>
