<?php

namespace App\Observers\Radius;

use App\Models\Customer;
use App\Models\Ont;
use App\Services\RadiusService;

/**
 * Kredensial PPPoE / Hotspot pelanggan saat ini tersimpan di tabel ONT,
 * jadi perubahan di ONT harus ikut disinkronkan ke RADIUS.
 */
class OntObserver
{
    protected const WATCHED = ['pppoe_user', 'pppoe_password', 'customer_id', 'free_hotspot', 'hotspot_user', 'hotspot_password'];

    public function __construct(protected RadiusService $radius) {}

    public function saved(Ont $ont): void
    {
        if (!$ont->wasRecentlyCreated && !$ont->wasChanged(self::WATCHED)) {
            return;
        }

        $this->radius->guard(function (RadiusService $radius) use ($ont) {
            // Pada event "saved", getOriginal() masih berisi nilai sebelum update
            $stale = array_filter([$ont->getOriginal('pppoe_user'), $ont->getOriginal('hotspot_user')]);

            $customer = $ont->customer_id ? Customer::with('ont')->find($ont->customer_id) : null;

            if ($customer) {
                $customer->setRelation('ont', $ont);
                $radius->syncCustomer($customer, $stale);
            } else {
                foreach (array_unique(array_merge($stale, array_filter([$ont->pppoe_user, $ont->hotspot_user]))) as $username) {
                    // Jangan pernah menghapus / memutus akun RADIUS jika masih digunakan oleh ONT aktif milik pelanggan lain!
                    if ($this->isUsernameOwnedByActiveOnt($username, $ont->id)) {
                        continue;
                    }
                    $radius->removeUser($username);
                    $radius->disconnect($username);
                }
            }
        });
    }

    public function deleted(Ont $ont): void
    {
        $this->radius->guard(function (RadiusService $radius) use ($ont) {
            foreach (array_unique(array_filter([$ont->pppoe_user, $ont->hotspot_user])) as $username) {
                if ($this->isUsernameOwnedByActiveOnt($username, $ont->id)) {
                    continue;
                }
                $radius->removeUser($username);
                $radius->disconnect($username);
            }
        });
    }

    protected function isUsernameOwnedByActiveOnt(string $username, ?int $ignoreOntId = null): bool
    {
        $lower = strtolower(trim($username));
        if ($lower === '') {
            return false;
        }

        return Ont::withoutGlobalScopes()
            ->whereNotNull('customer_id')
            ->whereRaw("LOWER(COALESCE(status, '')) NOT IN ('rusak', 'damaged', 'pending_return', 'inactive')")
            ->when($ignoreOntId, fn ($q) => $q->where('id', '!=', $ignoreOntId))
            ->where(function ($q) use ($lower) {
                $q->whereRaw('LOWER(TRIM(pppoe_user)) = ?', [$lower])
                    ->orWhereRaw('LOWER(TRIM(hotspot_user)) = ?', [$lower]);
            })
            ->exists();
    }
}
