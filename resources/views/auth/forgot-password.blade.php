@extends('layouts.guest')

@section('title', 'Recuperar contraseña')

@section('content')
<div class="card auth-card shadow-lg border-0 bg-white p-4">
    <div class="card-body">
        <h1 class="h4 fw-bold text-dark mb-3">Recuperar contraseña</h1>
        <p class="text-muted small">Introduce el correo registrado en tu cuenta para recibir un enlace de recuperación.</p>

        @if (session('status'))
            <div class="alert alert-success small" role="alert">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger small" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('password.email') }}">
            @csrf
            <div class="mb-3">
                <label for="email" class="form-label fw-semibold">Correo electrónico</label>
                <input type="email" name="email" id="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" maxlength="255" autocomplete="email" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary w-100">Enviar enlace de recuperación</button>
        </form>

        <div class="text-center mt-3">
            <a href="{{ route('login') }}" class="small">Volver al inicio de sesión</a>
        </div>
    </div>
</div>
@endsection
