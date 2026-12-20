<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyModule
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $user = $request->user();
        if ($user) {
            // Super Admin Holding selalu memiliki hak akses tak terbatas
            if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
                return $next($request);
            }

            // Periksa status operasional & izin modul perusahaan mitra
            $company = $user->company;
            if ($company && !$company->is_holding) {
                if (!$company->isOperational()) {
                    $statusLabel = $company->status === 'suspended' ? 'ditangguhkan (Suspend)' : 'dinonaktifkan';
                    $msg = "Akses perusahaan mitra ({$company->name}) sedang {$statusLabel}. Silakan hubungi Holding Pusat.";
                    if ($request->wantsJson()) {
                        return response()->json(['message' => $msg], 403);
                    }
                    abort(403, $msg);
                }

                if (!$company->hasModule($module)) {
                    if ($request->wantsJson()) {
                        return response()->json([
                            'message' => "Akses modul '{$module}' belum diaktifkan oleh Administrator Holding untuk perusahaan Anda.",
                        ], 403);
                    }

                    abort(403, "Akses modul '{$module}' belum diaktifkan oleh Administrator Holding untuk perusahaan Anda.");
                }
            }
        }

        return $next($request);
    }
}

