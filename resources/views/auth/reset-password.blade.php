@extends('layouts.guest')

@section('title', 'Restablecer contraseña')

@section('content')
<div class="card auth-card shadow-lg border-0 bg-white p-4">
    <div class="card-body">
        <h1 class="h4 fw-bold text-dark mb-3">Restablecer contraseña</h1>
        <p class="text-muted small">Escribe tu nueva contraseña. Debe tener al menos 8 caracteres.</p>

        @if ($errors->any())
            <div class="alert alert-danger small" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="mb-3">
                <label for="email" class="form-label fw-semibold">Correo electrónico</label>
                <input type="email" name="email" id="email" value="{{ old('email', $email) }}" class="form-control @error('email') is-invalid @enderror" maxlength="255" autocomplete="email" required autofocus>
            </div>
            <div class="mb-3">
                <label for="password" class="form-label fw-semibold">Nueva contraseña</label>
                <input type="password" name="password" id="password" class="form-control @error('password') is-invalid @enderror" minlength="8" autocomplete="new-password" required>
            </div>
            <div class="mb-3">
                <label for="password_confirmation" class="form-label fw-semibold">Confirmar contraseña</label>
                <input type="password" name="password_confirmation" id="password_confirmation" class="form-control" minlength="8" autocomplete="new-password" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Restablecer contraseña</button>
        </form>

        <div class="text-center mt-3">
            <a href="{{ route('password.request') }}" class="small">Solicitar otro enlace</a>
        </div>
    </div>
</div>
@endsection
