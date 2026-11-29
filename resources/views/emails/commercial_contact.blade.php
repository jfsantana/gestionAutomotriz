<!DOCTYPE html>
<html lang="es">
<head><meta charset="utf-8"><title>Consulta comercial de AutoBitácora</title></head>
<body style="font-family: Arial, sans-serif; color: #172b40; line-height: 1.6;">
    <h1>Consulta comercial de AutoBitácora</h1>
    <p>Solicitud enviada desde el formulario público, después de validar el captcha.</p>
    <dl>
        <dt><strong>Nombre y apellido</strong></dt><dd>{{ $fullName }}</dd>
        <dt><strong>Empresa</strong></dt><dd>{{ $companyName ?: 'Particular / empresa no indicada' }}</dd>
        <dt><strong>Correo de contacto</strong></dt><dd>{{ $contactEmail }}</dd>
        <dt><strong>Teléfono</strong></dt><dd>{{ $phone }}</dd>
    </dl>
    <h2>Mensaje</h2>
    <p style="white-space: pre-wrap;">{{ $inquiry ?: 'Sin comentarios adicionales.' }}</p>
    <p>Los datos y el mensaje fueron proporcionados por el visitante. No implican verificación de identidad ni titularidad del correo.</p>
</body>
</html>
