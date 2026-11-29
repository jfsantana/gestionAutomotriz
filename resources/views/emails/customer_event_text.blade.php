AutoBitácora - {{ $heading }}

Hola, {{ $customerName }}.

@foreach($details as $label => $value)
{{ $label }}: {{ $value }}
@endforeach

AutoBitácora: {{ route('dashboard') }}
