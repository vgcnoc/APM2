<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Ont;
use App\Models\Radius\RadAcct;
use App\Models\Radius\RadCheck;
use App\Models\Reseller;
use App\Models\Ticket;
use App\Models\Voucher;
use App\Services\RadiusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class CustomerAreaController extends Controller
{
    /**
     * Dapatkan profil customer yang tertaut dengan user login.
     */
    private function getCustomer()
    {
        $user = auth()->user();
        if (!$user) {
            return null;
        }

        // 1. Relasi langsung user->customer
        if ($user->customer) {
            return $user->customer;
        }

        // 2. Query langsung via user_id
        $customer = Customer::where('user_id', $user->id)->first();
        if ($customer) {
            return $customer;
        }

        // 3. Fallback matching via email jika user_id belum terhubung
        if (!empty($user->email)) {
            $customer = Customer::where('email', $user->email)->first();
            if ($customer) {
                // Auto-link user_id agar request berikutnya instan
                $customer->update(['user_id' => $user->id]);
                return $customer;
            }
        }

        // 4. Cek jika terhubung via Akun Reseller
        $reseller = Reseller::where('user_id', $user->id)->first();
        if ($reseller && $reseller->customer) {
            return $reseller->customer;
        }

        return null;
    }

    /**
     * Periksa apakah user memiliki peran staf/admin
     */
    private function isStaffUser($user): bool
    {
        if (!$user) return false;
        $staffRoles = ['admin', 'superadmin', 'super admin', 'dispatcher', 'auditor', 'management'];
        if (in_array(strtolower($user->role ?? ''), $staffRoles)) {
            return true;
        }
        if (method_exists($user, 'hasRole') && $user->hasRole($staffRoles)) {
            return true;
        }
        return false;
    }

    public function dashboard(RadiusService $radius)
    {
        $user = auth()->user();
        $ownCustomer = $this->getCustomer();
        $customer = $ownCustomer;

        // OPSI A: Jika user adalah Mitra Reseller murni (tanpa paket langganan internet rumah), alihkan ke portal reseller
        $isReseller = ($user->role === 'reseller' || Reseller::where('user_id', $user->id)->exists());
        if (!$this->isStaffUser($user) && $isReseller && (!$customer || !$customer->package_id)) {
            return redirect()->route('client-area.dashboard');
        }

        if (!$customer) {
            if ($this->isStaffUser($user)) {
                $customer = Customer::with(['package', 'ont', 'areaModel'])->first();
            }
            if (!$customer) {
                // Mencegah redirect loop tak berujung jika user adalah pelanggan tanpa data customer
                return Inertia::render('CustomerArea/NoCustomer', [
                    'user' => $user
                ]);
            }
        }

        // Ambil invoice tertunggak paling mutakhir
        $latestInvoice = Invoice::where('customer_id', $customer->id)
            ->whereIn('status', ['unpaid', 'overdue', 'partial'])
            ->where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('status', '!=', 'cancelled')
            ->latest('due_date')
            ->first();

        // Load relasi paket, ONT, dan area pelanggan
        $customer->load(['package', 'ont', 'areaModel']);

        $isReseller = ($user->role === 'reseller')
            || (method_exists($user, 'hasRole') && $user->hasRole('reseller'))
            || Reseller::where('user_id', $user->id)->exists();

        $isIsolated = ($customer && ($customer->status === 'suspended' || !empty($customer->billing_isolated_at) || $customer->service_status === 'isolir'));
        $isolationData = $isIsolated ? \App\Http\Controllers\CustomerIsolationController::getCustomerIsolationData($customer, $user->id) : null;

        $hotspotAccount = $this->buildHotspotAccountProp($customer, $ownCustomer !== null, $isIsolated, $radius);

        return Inertia::render('CustomerArea/Dashboard', [
            'customer' => $customer,
            'latestInvoice' => $latestInvoice,
            'isReseller' => $isReseller,
            'isIsolated' => $isIsolated,
            'isolationData' => $isolationData,
            'hotspotAccount' => $hotspotAccount,
        ]);
    }

    /**
     * Siapkan data akun Hotspot/Member untuk ditampilkan di Portal Pelanggan.
     * Mengembalikan null jika pelanggan bukan paket Hotspot/Member (mis. PPPoE).
     */
    private function buildHotspotAccountProp(Customer $customer, bool $isOwnCustomer, bool $isIsolated, RadiusService $radius): ?array
    {
        $ont = $customer->ont;
        if (!$radius->isHotspotPackageCustomer($customer, $ont)) {
            return null;
        }

        $currentUser = trim((string) ($ont?->hotspot_user ?: $ont?->pppoe_user ?: ''));
        $currentPass = (string) ($ont?->hotspot_password ?: $ont?->pppoe_password ?: '');

        $onlineSessions = [];
        if ($currentUser !== '' && $radius->enabled()) {
            try {
                $lookup = array_values(array_unique(array_filter([
                    $currentUser,
                    trim((string) ($ont?->pppoe_user ?? '')),
                    trim((string) ($ont?->hotspot_user ?? '')),
                ])));

                $onlineSessions = RadAcct::online()
                    ->fresh()
                    ->whereIn('username', $lookup)
                    ->orderByDesc('acctstarttime')
                    ->get(['radacctid', 'username', 'framedipaddress', 'callingstationid', 'acctstarttime'])
                    ->map(fn ($s) => [
                        'ip' => $s->framedipaddress ?: '-',
                        'mac' => $s->callingstationid ?: '-',
                        'started_at' => $s->acctstarttime ? (string) $s->acctstarttime : null,
                    ])
                    ->values()
                    ->all();
            } catch (\Throwable $e) {
                $onlineSessions = [];
            }
        }

        $disabledReason = null;
        if (!$isOwnCustomer) {
            $disabledReason = 'Mode pratinjau staf: hanya pemilik akun pelanggan yang dapat mengubah username & password.';
        } elseif (!$ont) {
            $disabledReason = 'Akun Hotspot/Member Anda belum teraktivasi oleh admin.';
        } elseif ($customer->connection_disabled) {
            $disabledReason = 'Koneksi Anda sedang dinonaktifkan sementara oleh admin. Hubungi support untuk bantuan.';
        } elseif (!in_array($customer->status, ['active', 'suspended'], true)) {
            $disabledReason = 'Perubahan akun hanya tersedia saat status langganan Anda sudah aktif.';
        }

        return [
            'eligible' => true,
            'can_edit' => $disabledReason === null,
            'disabled_reason' => $disabledReason,
            'username' => $currentUser,
            'password' => $currentPass,
            'shared_device' => max(1, (int) ($customer->package?->shared_device ?? 1)),
            'online_count' => count($onlineSessions),
            'online_sessions' => $onlineSessions,
            'is_isolated' => $isIsolated,
        ];
    }

    /**
     * Validasi anti-duplikasi yang aman privasi untuk portal pelanggan
     * (tidak membocorkan nama/kode pelanggan lain).
     */
    private function findSelfServiceUsernameConflict(string $username, Ont $ont, Customer $customer, RadiusService $radius): ?string
    {
        $trimmed = trim($username);
        $lower = mb_strtolower($trimmed);

        // 1. Cek bentrok dengan ONT / pelanggan lain (baik PPPoE maupun Hotspot)
        $dupOnt = Ont::withoutGlobalScopes()
            ->where('id', '!=', $ont->id)
            ->where(function ($q) use ($lower) {
                $q->whereRaw('LOWER(TRIM(pppoe_user)) = ?', [$lower])
                  ->orWhereRaw('LOWER(TRIM(hotspot_user)) = ?', [$lower]);
            })
            ->exists();

        if ($dupOnt) {
            return "Username '{$trimmed}' sudah digunakan oleh pengguna lain. Silakan pilih username yang berbeda.";
        }

        // 2. Cek bentrok dengan Voucher lain
        $dupVoucher = Voucher::withoutGlobalScopes()
            ->where(function ($q) use ($lower) {
                $q->whereRaw('LOWER(TRIM(username)) = ?', [$lower])
                  ->orWhereRaw('LOWER(TRIM(code)) = ?', [$lower]);
            })
            ->where(function ($q) use ($customer) {
                $q->whereNull('customer_id')
                  ->orWhere('customer_id', '!=', $customer->id);
            })
            ->exists();

        if ($dupVoucher) {
            return "Username '{$trimmed}' sudah digunakan oleh akun/voucher lain. Silakan pilih username yang berbeda.";
        }

        // 3. Cek bentrok langsung di VizBillRadius radcheck (kecuali username lama milik ONT ini sendiri)
        if ($radius->enabled()) {
            try {
                $ownUsers = array_values(array_unique(array_map('mb_strtolower', array_filter([
                    trim((string) ($ont->pppoe_user ?? '')),
                    trim((string) ($ont->hotspot_user ?? '')),
                ]))));

                if (!in_array($lower, $ownUsers, true)) {
                    $existsInRad = RadCheck::whereRaw('LOWER(TRIM(username)) = ?', [$lower])->exists();
                    if ($existsInRad) {
                        return "Username '{$trimmed}' sudah terdaftar di sistem jaringan. Silakan pilih username yang berbeda.";
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("[CustomerArea] Gagal cek radcheck untuk username '{$trimmed}': " . $e->getMessage());
            }
        }

        return null;
    }

    /**
     * Endpoint real-time cek ketersediaan username Hotspot/Member di Portal Pelanggan.
     */
    public function checkHotspotUsername(Request $request, RadiusService $radius): JsonResponse
    {
        $customer = $this->getCustomer();
        if (!$customer) {
            return response()->json(['available' => false, 'message' => 'Profil pelanggan tidak ditemukan.'], 403);
        }

        $customer->load(['package', 'ont']);
        if (!$customer->ont || !$radius->isHotspotPackageCustomer($customer, $customer->ont)) {
            return response()->json(['available' => false, 'message' => 'Fitur ini khusus untuk paket Hotspot / Member.'], 403);
        }

        $username = trim((string) $request->query('username', $request->input('username', '')));
        $currentUser = trim((string) ($customer->ont->hotspot_user ?: $customer->ont->pppoe_user ?: ''));

        if ($username === '') {
            return response()->json(['available' => false, 'message' => 'Username tidak boleh kosong.']);
        }

        if (mb_strlen($username) < 4 || mb_strlen($username) > 64) {
            return response()->json(['available' => false, 'message' => 'Username harus terdiri dari 4 hingga 64 karakter.']);
        }

        if (preg_match('/[\x00-\x1F\x7F"\'\\\\]/', $username)) {
            return response()->json(['available' => false, 'message' => 'Username mengandung karakter yang tidak diizinkan.']);
        }

        if ($username !== $currentUser && !preg_match('/^[A-Za-z0-9._@-]+$/', $username)) {
            return response()->json([
                'available' => false,
                'message' => 'Username hanya boleh huruf, angka, titik (.), garis bawah (_), strip (-), atau @ tanpa spasi.',
            ]);
        }

        if ($currentUser !== '' && strcasecmp($username, $currentUser) === 0) {
            return response()->json([
                'available' => true,
                'is_current' => true,
                'message' => 'Menggunakan username aktif Anda saat ini.',
            ]);
        }

        $conflict = $this->findSelfServiceUsernameConflict($username, $customer->ont, $customer, $radius);
        if ($conflict) {
            return response()->json(['available' => false, 'message' => $conflict]);
        }

        return response()->json([
            'available' => true,
            'is_current' => false,
            'message' => 'Username tersedia dan dapat digunakan.',
        ]);
    }

    /**
     * Ubah Username & Password Hotspot/Member secara mandiri dari Portal Pelanggan,
     * sinkronkan ke VizBillRadius, dan auto-kick semua sesi online (CoA + RouterOS API + hapus cookie).
     */
    public function updateHotspotCredentials(Request $request, RadiusService $radius): JsonResponse
    {
        $customer = $this->getCustomer();
        if (!$customer) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak terhubung ke profil pelanggan.',
            ], 403);
        }

        $customer->load(['package', 'ont']);
        $ont = $customer->ont;

        if (!$radius->isHotspotPackageCustomer($customer, $ont)) {
            return response()->json([
                'success' => false,
                'message' => 'Fitur ubah username & password mandiri hanya tersedia khusus untuk paket Hotspot / Member.',
            ], 403);
        }

        if (!$ont) {
            return response()->json([
                'success' => false,
                'message' => 'Data akun Hotspot Anda belum teraktivasi. Silakan hubungi admin.',
            ], 422);
        }

        if ($customer->connection_disabled) {
            return response()->json([
                'success' => false,
                'message' => 'Koneksi Anda sedang dinonaktifkan oleh admin sehingga akun tidak dapat diubah saat ini.',
            ], 403);
        }

        if (!in_array($customer->status, ['active', 'suspended'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Status langganan Anda belum aktif.',
            ], 403);
        }

        $rawUser = trim((string) $request->input('hotspot_user', ''));
        $rawPass = (string) $request->input('hotspot_password', '');
        $currentUserPre = trim((string) ($ont->hotspot_user ?: $ont->pppoe_user ?: ''));

        $errors = [];
        if ($rawUser === '') {
            $errors['hotspot_user'] = ['Username Hotspot wajib diisi.'];
        } elseif (mb_strlen($rawUser) < 4 || mb_strlen($rawUser) > 64) {
            $errors['hotspot_user'] = ['Username harus terdiri dari 4 hingga 64 karakter.'];
        } elseif (preg_match('/[\x00-\x1F\x7F"\'\\\\]/', $rawUser)) {
            $errors['hotspot_user'] = ['Username mengandung karakter yang tidak diizinkan.'];
        } elseif ($rawUser !== $currentUserPre && !preg_match('/^[A-Za-z0-9._@-]+$/', $rawUser)) {
            $errors['hotspot_user'] = ['Username hanya boleh huruf, angka, titik (.), garis bawah (_), strip (-), atau @ tanpa spasi.'];
        }

        if ($rawPass === '') {
            $errors['hotspot_password'] = ['Password Hotspot wajib diisi.'];
        } elseif (strlen($rawPass) < 4 || strlen($rawPass) > 64) {
            $errors['hotspot_password'] = ['Password harus terdiri dari 4 hingga 64 karakter.'];
        } elseif (!preg_match('/^[\x21-\x7E]+$/', $rawPass) || preg_match('/["\'\\\\]/', $rawPass)) {
            $errors['hotspot_password'] = ['Password hanya boleh menggunakan huruf, angka, dan simbol standar tanpa spasi atau tanda kutip.'];
        }

        if (!empty($errors)) {
            return response()->json([
                'success' => false,
                'message' => collect($errors)->flatten()->first(),
                'errors' => $errors,
            ], 422);
        }

        $lock = Cache::lock('customer:hotspot-cred:' . $customer->id, 20);
        if (!$lock->get()) {
            return response()->json([
                'success' => false,
                'message' => 'Permintaan perubahan sedang diproses. Mohon tunggu beberapa detik.',
            ], 429);
        }

        $oldSnapshot = null;
        $oldUsernames = [];
        $lockedOntId = $ont->id;

        try {
            $txResult = DB::transaction(function () use ($lockedOntId, $customer, $rawUser, $rawPass, $radius) {
                $lockedOnt = Ont::withoutGlobalScopes()->where('id', $lockedOntId)->lockForUpdate()->first();
                if (!$lockedOnt) {
                    return ['error' => 'Data akun Hotspot tidak ditemukan.', 'status' => 422];
                }

                $curUser = trim((string) ($lockedOnt->hotspot_user ?: $lockedOnt->pppoe_user ?: ''));
                $curPass = (string) ($lockedOnt->hotspot_password ?: $lockedOnt->pppoe_password ?: '');

                if ($rawUser === $curUser && $rawPass === $curPass) {
                    return [
                        'error' => 'Username dan password baru sama dengan yang sedang Anda gunakan.',
                        'status' => 422,
                    ];
                }

                $conflict = $this->findSelfServiceUsernameConflict($rawUser, $lockedOnt, $customer, $radius);
                if ($conflict) {
                    return [
                        'error' => $conflict,
                        'field' => 'hotspot_user',
                        'status' => 422,
                    ];
                }

                $oldSnapshot = [
                    'pppoe_user' => $lockedOnt->pppoe_user,
                    'pppoe_password' => $lockedOnt->pppoe_password,
                    'hotspot_user' => $lockedOnt->hotspot_user,
                    'hotspot_password' => $lockedOnt->hotspot_password,
                ];

                $oldUsers = array_values(array_unique(array_filter([
                    trim((string) ($lockedOnt->pppoe_user ?? '')),
                    trim((string) ($lockedOnt->hotspot_user ?? '')),
                ])));

                // Selaraskan pppoe_user/hotspot_user & password sesuai standar paket Hotspot/Member
                $lockedOnt->pppoe_user = $rawUser;
                $lockedOnt->hotspot_user = $rawUser;
                $lockedOnt->pppoe_password = $rawPass;
                $lockedOnt->hotspot_password = $rawPass;
                $lockedOnt->saveQuietly();

                try {
                    AuditLog::createLog(
                        'Pelanggan Ubah Kredensial Hotspot/Member',
                        'CustomerHotspotCredential',
                        ['username' => $curUser],
                        ['username' => $rawUser, 'password_changed' => $rawPass !== $curPass],
                        "Pelanggan {$customer->name} ({$customer->customer_code}) mengubah kredensial Hotspot/Member secara mandiri di portal pelanggan."
                    );
                } catch (\Throwable $e) {
                    Log::warning('[CustomerArea] AuditLog error: ' . $e->getMessage());
                }

                return [
                    'ok' => true,
                    'old_snapshot' => $oldSnapshot,
                    'old_usernames' => $oldUsers,
                ];
            });

            if (empty($txResult['ok'])) {
                $payload = [
                    'success' => false,
                    'message' => $txResult['error'] ?? 'Gagal memperbarui kredensial.',
                ];
                if (!empty($txResult['field'])) {
                    $payload['errors'] = [$txResult['field'] => [$txResult['error']]];
                }
                return response()->json($payload, $txResult['status'] ?? 422);
            }

            $oldSnapshot = $txResult['old_snapshot'];
            $oldUsernames = $txResult['old_usernames'];

            $freshCustomer = Customer::withoutGlobalScopes()
                ->with(['package'])
                ->find($customer->id);
            $freshOnt = Ont::withoutGlobalScopes()->find($lockedOntId);
            if ($freshCustomer && $freshOnt) {
                $freshCustomer->setRelation('ont', $freshOnt);
            }

            // Sinkronkan ke VizBillRadius terlebih dahulu SEBELUM kick agar perangkat tidak bisa reconnect pakai akun lama
            if ($radius->enabled() && $freshCustomer) {
                try {
                    foreach ($oldUsernames as $oldUser) {
                        if (!$radius->isActiveCustomerPppoeUsername($oldUser, $lockedOntId)) {
                            $radius->removeUser($oldUser);
                        }
                    }
                    $radius->syncCustomer($freshCustomer);
                } catch (\Throwable $e) {
                    // Rollback ONT agar database aplikasi & RADIUS tidak pernah tidak sinkron
                    Log::error("[CustomerArea] Gagal sinkron RADIUS customer #{$customer->id}, rollback ONT: " . $e->getMessage());
                    if ($oldSnapshot) {
                        Ont::withoutGlobalScopes()->where('id', $lockedOntId)->update($oldSnapshot);
                    }
                    return response()->json([
                        'success' => false,
                        'message' => 'Gagal menyinkronkan akun ke server RADIUS. Perubahan dibatalkan, silakan coba lagi.',
                    ], 500);
                }
            }

            // Jadwalkan auto-kick seluruh sesi online setelah response HTTP terkirim ke browser
            // (sehingga pelanggan yang mengakses portal lewat WiFi Hotspot tetap menerima konfirmasi sukses sebelum koneksinya terputus!)
            $kickUsernames = array_values(array_unique(array_filter(array_merge($oldUsernames, [$rawUser]))));
            if ($freshCustomer && !empty($kickUsernames)) {
                app()->terminating(function () use ($freshCustomer, $kickUsernames) {
                    try {
                        if (function_exists('fastcgi_finish_request')) {
                            usleep(250000);
                        }
                        app(RadiusService::class)->forceDisconnectUsernames($freshCustomer, $kickUsernames, true);
                    } catch (\Throwable $e) {
                        Log::warning("[CustomerArea] Auto-kick terminating error customer #{$freshCustomer->id}: " . $e->getMessage());
                    }
                });
            }

            return response()->json([
                'success' => true,
                'message' => 'Username & password Hotspot berhasil diperbarui! Semua sesi online sebelumnya otomatis diputus — silakan login ulang menggunakan akun baru Anda.',
                'username' => $rawUser,
                'password' => $rawPass,
                'online_count' => 0,
                'online_sessions' => [],
            ]);
        } finally {
            $lock->release();
        }
    }

    public function billing()
    {
        $user = auth()->user();
        $customer = $this->getCustomer();

        // OPSI A: Jika user adalah Mitra Reseller murni (tanpa paket langganan internet rumah), alihkan ke billing reseller
        $isReseller = ($user->role === 'reseller' || Reseller::where('user_id', $user->id)->exists());
        if (!$this->isStaffUser($user) && $isReseller && (!$customer || !$customer->package_id)) {
            return redirect()->route('client-area.billing');
        }

        if (!$customer) {
            if ($this->isStaffUser($user)) {
                $customer = Customer::with('package')->first();
            }
            if (!$customer) {
                return Inertia::render('CustomerArea/NoCustomer', [
                    'user' => $user
                ]);
            }
        }

        $invoices = Invoice::where('customer_id', $customer->id)
            ->where('is_reseller_balance', false)
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('status', '!=', 'cancelled')
            ->latest('id')
            ->paginate(10);

        return Inertia::render('CustomerArea/Billing', [
            'customer' => $customer,
            'invoices' => $invoices
        ]);
    }

    public function tickets()
    {
        return redirect()->route('customer-area.dashboard');
    }

    /**
     * Pelanggan membuat tiket keluhan / gangguan baru dari portal
     */
    public function storeTicket(Request $request)
    {
        return redirect()->route('customer-area.dashboard');
    }
}
