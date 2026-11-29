<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResetLocalSystemRequest;
use App\Services\LocalSystemResetService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class LocalSystemResetController extends Controller
{
    public function show(Request $request, LocalSystemResetService $reset): View
    {
        Gate::authorize('reset-local-system');

        return view('profile.reset-local-system', [
            'summary' => $reset->summary($request->user()),
            'databaseName' => DB::connection()->getDatabaseName(),
        ]);
    }

    public function store(ResetLocalSystemRequest $request, LocalSystemResetService $reset): RedirectResponse
    {
        try {
            $failedFiles = $reset->reset($request->user());
        } catch (QueryException $exception) {
            report($exception);

            return back()->with('error', 'No se pudo reiniciar la base de datos. La transacción fue revertida y los archivos no se borraron. Revisa los registros del servidor.');
        }

        $request->user()->refresh();
        $request->session()->regenerate();

        if ($failedFiles !== []) {
            return redirect()->route('local-system-reset.show')->withErrors([
                'reset' => 'Los datos de pruebas fueron eliminados, pero no se pudieron borrar '.count($failedFiles).' archivos asociados. No es un reinicio completo: revisa las rutas y permisos indicados en los registros del servidor.',
            ]);
        }

        return redirect()->route('dashboard')->with('success', 'Datos de pruebas eliminados. Se conservaron tu cuenta, los planes, las tarifas y las políticas. Puedes comenzar desde cero sin cerrar sesión.');
    }
}
