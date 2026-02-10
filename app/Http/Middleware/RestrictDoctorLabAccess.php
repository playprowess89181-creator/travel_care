<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RestrictDoctorLabAccess
{
    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check() && (Auth::user()->isDoctor() || Auth::user()->isLaboratory())) {
            return redirect()->route('profile.index');
        }

        return $next($request);
    }
}
