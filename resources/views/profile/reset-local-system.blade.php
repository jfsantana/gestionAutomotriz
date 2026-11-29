@extends('layouts.app')

@section('title', 'Reiniciar datos de pruebas')

@section('content')
<div class="mb-4">
    <h1 class="h4 fw-bold">Reiniciar datos de pruebas</h1>
    <p class="text-muted mb-0">Disponible únicamente para jsantana con rol Superadministrador en el entorno local.</p>
    <p class="text-muted mt-2 mb-0">Base de datos que se limpiará: <strong>{{ $databaseName }}</strong>. Comprueba que corresponde a tu instalación de pruebas.</p>
</div>

<div class="alert alert-danger" role="alert">
    <h2 class="h6 fw-bold">El borrado es definitivo e irreversible</h2>
    <p>Se eliminarán clientes, vehículos, servicios, mantenimientos, empresas y talleres, todos los demás usuarios, pagos de clientes y talleres, suscripciones asignadas, invitaciones y trabajos pendientes. Incluye registros dados de baja y fotos y logotipos asociados.</p>
    <p class="mb-0">Se conservarán tu cuenta y contraseña, los planes, las tarifas, las políticas y el catálogo de marcas. No se borrarán archivos generales de la aplicación. Cierra otras sesiones y realiza un respaldo antes de continuar si necesitas conservar información.</p>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h6 fw-bold">Registros que se eliminarán</h2>
        <ul class="list-group list-group-flush">
            @foreach($summary as $label => $count)
                <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2 px-0">
                    <span>{{ $label }}</span>
                    <span class="badge text-bg-secondary">{{ number_format($count) }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <h2 class="h6 fw-bold mb-3">Confirmar reinicio del entorno local</h2>
        <form method="POST" action="{{ route('local-system-reset.store') }}">
            @csrf
            <div class="mb-3">
                <label for="reset-password" class="form-label">Tu contraseña actual</label>
                <input type="password" name="password" id="reset-password" class="form-control" autocomplete="current-password" required>
            </div>
            <div class="mb-3">
                <label for="reset-confirmation" class="form-label">Escribe exactamente <strong>BORRAR DATOS DE PRUEBAS</strong></label>
                <input type="text" name="confirmation" id="reset-confirmation" value="{{ old('confirmation') }}" class="form-control" autocomplete="off" required>
            </div>
            <div class="form-check mb-4">
                <input type="checkbox" name="understand_deletion" value="1" id="reset-understand" class="form-check-input" required>
                <label for="reset-understand" class="form-check-label">Entiendo que el borrado es irreversible y he realizado un respaldo si necesito conservar los datos.</label>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-danger">Eliminar datos de pruebas definitivamente</button>
                <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary">Cancelar</a>
            </div>
        </form>
    </div>
</div>
@endsection
