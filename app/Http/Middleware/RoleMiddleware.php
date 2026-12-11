<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Cek apakah user memiliki salah satu role yang diizinkan.
     *
     * Penggunaan di route: ->middleware('role:admin,noc')
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        // Admin dan Superadmin memiliki hak akses penuh (bypass)
        $userRole = strtolower(trim((string) $user->role));
        if (in_array($userRole, ['admin', 'superadmin', 'super admin', 'super-admin']) || (method_exists($user, 'hasRole') && ($user->hasRole('admin') || $user->hasRole('super admin') || $user->hasRole('superadmin')))) {
            return $next($request);
        }

        // Cek custom role (string) ATAU Spatie roles (dukung delimiter koma maupun pipa '|')
        $allowedRoles = [];
        foreach ($roles as $roleItem) {
            foreach (explode('|', $roleItem) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $allowedRoles[] = $part;
                }
            }
        }

        if (in_array($user->role, $allowedRoles, true) || in_array($userRole, array_map('strtolower', $allowedRoles), true) || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($allowedRoles))) {
            return $next($request);
        }

        abort(403, 'Anda tidak memiliki akses ke halaman ini.');
    }
}
