<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Membatasi halaman sesuai peran yang tersimpan pada akun.
     */
    public function handle(Request $request, Closure $next, string $role): Response
    {
        if (! $request->user() || $request->user()->role !== $role) {
            $message = $role === 'employee'
                ? 'Halaman absensi hanya untuk akun karyawan. Keluar dari akun HR, lalu masuk dengan email dan kata sandi karyawan.'
                : 'Anda tidak memiliki akses ke halaman ini.';

            abort(403, $message);
        }

        return $next($request);
    }
}
