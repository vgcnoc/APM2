<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use App\Models\Reseller;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
        if (
            in_array($userRole, ['admin', 'superadmin', 'super admin', 'super-admin'], true)
            || (method_exists($user, 'hasRole') && (
                $user->hasRole('admin')
                || $user->hasRole('super admin')
                || $user->hasRole('superadmin')
                || $user->hasRole('super-admin')
            ))
        ) {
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

        $allowedRolesLower = array_map('strtolower', $allowedRoles);

        if (
            in_array($user->role, $allowedRoles, true)
            || in_array($userRole, $allowedRolesLower, true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($allowedRoles))
        ) {
            // Jika user mengakses rute pelanggan murni (role customer/pelanggan), tolak bila akun pelanggannya berstatus terminated/canceled
            $isPureCustomer = in_array($userRole, ['customer', 'pelanggan'], true)
                || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['customer', 'pelanggan']));
            if ($isPureCustomer && Schema::hasTable('customers') && Schema::hasColumn('customers', 'status')) {
                $onlyTerminatedCustomer = Customer::withoutGlobalScopes()
                    ->where('user_id', $user->id)
                    ->whereIn(DB::raw('LOWER(TRIM(COALESCE(status, "")))'), ['terminated', 'canceled', 'cancelled'])
                    ->exists()
                    && !$this->hasLinkedCustomer($user);
                if ($onlyTerminatedCustomer) {
                    abort(403, 'Layanan pelanggan Anda berstatus nonaktif/putus. Hubungi Admin/CS jika ingin reaktivasi.');
                }
            }
            return $next($request);
        }

        // Dukungan akun hybrid (mis. karyawan/teknisi/maintenance yang juga berlangganan internet atau menjadi mitra reseller)
        if (in_array('customer', $allowedRolesLower, true) && $this->hasLinkedCustomer($user)) {
            return $next($request);
        }

        if ((in_array('reseller', $allowedRolesLower, true) || in_array('biller', $allowedRolesLower, true)) && $this->hasLinkedReseller($user)) {
            return $next($request);
        }

        abort(403, 'Anda tidak memiliki akses ke halaman ini.');
    }

    /**
     * Cek apakah user tertaut ke profil pelanggan yang tidak berstatus terminated/canceled.
     */
    private function hasLinkedCustomer($user): bool
    {
        if (!Schema::hasTable('customers') || !Schema::hasColumn('customers', 'user_id')) {
            return false;
        }

        $activeStatusFilter = function ($query) {
            $query->whereNull('status')
                ->orWhereNotIn(DB::raw('LOWER(TRIM(status))'), ['terminated', 'canceled', 'cancelled']);
        };

        $directMatch = Customer::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where($activeStatusFilter)
            ->exists();

        if ($directMatch) {
            return true;
        }

        if (!empty($user->email) && Schema::hasColumn('customers', 'email')) {
            $emailMatch = Customer::withoutGlobalScopes()
                ->whereNull('user_id')
                ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim((string) $user->email))])
                ->where($activeStatusFilter)
                ->exists();

            if ($emailMatch) {
                return true;
            }
        }

        if (Schema::hasTable('resellers') && Schema::hasColumn('resellers', 'customer_id')) {
            $customerId = Reseller::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->whereNotNull('customer_id')
                ->value('customer_id');

            if ($customerId) {
                return Customer::withoutGlobalScopes()
                    ->where('id', $customerId)
                    ->where($activeStatusFilter)
                    ->exists();
            }
        }

        return false;
    }

    /**
     * Cek apakah user tertaut ke akun mitra reseller yang aktif.
     */
    private function hasLinkedReseller($user): bool
    {
        if (!Schema::hasTable('resellers') || !Schema::hasColumn('resellers', 'user_id')) {
            return false;
        }

        $linkedCustomerId = null;
        if (Schema::hasTable('customers') && Schema::hasColumn('customers', 'user_id')) {
            $linkedCustomerId = Customer::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->value('id');
        }

        $query = Reseller::withoutGlobalScopes()->where(function ($q) use ($user, $linkedCustomerId) {
            $q->where('user_id', $user->id);
            if ($linkedCustomerId && Schema::hasColumn('resellers', 'customer_id')) {
                $q->orWhere('customer_id', $linkedCustomerId);
            }
        });

        if (Schema::hasColumn('resellers', 'is_active')) {
            $query->where('is_active', true);
        }

        if (Schema::hasColumn('resellers', 'status')) {
            $query->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'pending');
            });
        }

        return $query->exists();
    }
}
