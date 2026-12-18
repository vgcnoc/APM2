<?php

namespace App\Services;

use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Apply delete permissions and ownership without bypassing the company scope. */
class VoucherDeletionAccess
{
    public function scope(Builder $query, ?User $user, string $portal): Builder
    {
        if (!$user) return $query->whereRaw('1 = 0');
        $paid = $user->can('vouchers_delete');
        $free = $user->can('vouchers_free_delete');
        if (!$paid && !$free) return $query->whereRaw('1 = 0');

        $role = strtolower(trim((string) $user->role));
        $externalRoles = ['reseller', 'biller', 'customer', 'pelanggan', 'affiliate', 'mitra'];
        $external = in_array(strtolower($portal), ['reseller', 'customer', 'affiliate'], true)
            || in_array($role, $externalRoles, true) || $user->hasAnyRole($externalRoles);
        if ($external) {
            $reseller = Reseller::query()->where('user_id', $user->id)->first();
            if (!$reseller && $user->customer) {
                $reseller = Reseller::query()->where('customer_id', $user->customer->id)->first();
            }
            if (!$reseller) return $query->whereRaw('1 = 0');
            $query->where('vouchers.reseller_id', $reseller->id);
        }

        if ($paid && !$free) {
            $query->where('vouchers.is_free', false)
                ->where(fn ($q) => $q->whereNull('vouchers.payment_method')->orWhere('vouchers.payment_method', '!=', 'free'))
                ->whereDoesntHave('profile', fn ($q) => $q->where('price', 0));
        } elseif ($free && !$paid) {
            $query->where(fn ($q) => $q->where('vouchers.is_free', true)
                ->orWhere('vouchers.payment_method', 'free')
                ->orWhereHas('profile', fn ($p) => $p->where('price', 0)));
        }
        return $query;
    }
}
