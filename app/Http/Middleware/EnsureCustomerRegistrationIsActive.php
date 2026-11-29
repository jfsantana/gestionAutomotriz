<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCustomerRegistrationIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->role === 'customer' && $user->account_status === 'INCOMPLETE'
            && ! $request->routeIs('logout')) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'username' => 'Tu cuenta fue suspendida porque no registraste tu primer vehículo dentro de 72 horas. Contacta a AutoBitácora para solicitar su reactivación.',
            ]);
        }

        return $next($request);
    }
}
