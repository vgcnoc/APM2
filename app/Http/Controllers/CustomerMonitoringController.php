<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Setting;
use App\Services\RadiusService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerMonitoringController extends Controller
{
    public function index(Request $request): Response
    {
        $today = Carbon::today()->toDateString();
        $tab = $request->query('tab', 'menunggak');
        $search = $request->query('search');
        $areaId = $request->query('area_id');
        $severity = $request->query('severity', 'all');
        $promiseFilter = $request->query('promise_filter', 'all');
        $stopReason = $request->query('stop_reason', 'all');

        $isRestricted = auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('monitoring_pelanggan_view_all') && !auth()->user()->can('customers_all_view_all');
        $isAreaRestricted = $isRestricted;
        $userAreaIds = auth()->check() ? auth()->user()->getAccessibleAreaIds() : [];

        $isMasked = \App\Services\DataPrivacyMaskingService::isEnabledForUser(null, 'monitoring_pelanggan');
        $maskedCustomerIds = $isMasked ? \App\Services\DataPrivacyMaskingService::getMaskedCustomerIds() : [];

        // Scoping closures (all, area, own)
        $scopeCustomerArea = function ($query) use ($isRestricted, $userAreaIds, $isMasked, $maskedCustomerIds) {
            if ($isMasked) {
                $query->whereIn('customers.id', !empty($maskedCustomerIds) ? $maskedCustomerIds : [0]);
            }
            if ($isRestricted) {
                if (auth()->user()->can('monitoring_pelanggan_view_area') || auth()->user()->can('customers_all_view_area')) {
                    $query->whereIn('area_id', $userAreaIds);
                } else {
                    $query->where('sales_id', auth()->id());
                }
            }
        };

        $scopeInvoiceArea = function ($query) use ($isRestricted, $userAreaIds, $isMasked, $maskedCustomerIds) {
            if ($isMasked) {
                $query->whereIn('invoices.customer_id', !empty($maskedCustomerIds) ? $maskedCustomerIds : [0]);
            }
            if ($isRestricted) {
                if (auth()->user()->can('monitoring_pelanggan_view_area') || auth()->user()->can('customers_all_view_area')) {
                    $query->whereHas('customer', function($cq) use ($userAreaIds) {
                        $cq->whereIn('area_id', $userAreaIds);
                    });
                } else {
                    $query->whereHas('customer', function($cq) {
                        $cq->where('sales_id', auth()->id());
                    });
                }
            }
        };

        // Filter Area & Search helper untuk query Customer
        $applyCustomerFilter = function ($q) use ($areaId, $search) {
            if ($areaId) {
                $areaName = Area::find($areaId)?->name;
                $q->where(fn($sub) => $sub->where('area_id', $areaId)->when($areaName, fn($s) => $s->orWhere('area', $areaName)));
            }
            if ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                });
            }
        };

        // Filter Area & Search helper untuk query Invoice
        $applyInvoiceCustomerFilter = function ($q) use ($areaId, $search) {
            if ($areaId) {
                $areaName = Area::find($areaId)?->name;
                $q->whereHas('customer', fn($c) => $c->where(fn($sub) => $sub->where('area_id', $areaId)->when($areaName, fn($s) => $s->orWhere('area', $areaName))));
            }
            if ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($c) use ($search) {
                            $c->where('name', 'like', "%{$search}%")
                              ->orWhere('customer_code', 'like', "%{$search}%")
                              ->orWhere('phone', 'like', "%{$search}%")
                              ->orWhere('address', 'like', "%{$search}%");
                        });
                });
            }
        };

        // ── 1. STATS RINGKASAN GLOBAL (KONTEKSTUAL AREA & SEARCH) ──
        // Pelanggan menunggak (memiliki invoice belum lunas yang telah lewat jatuh tempo dan bukan terminated/pencabutan)
        $menunggakCustomerQuery = Customer::excludeTerminatedAndPencabutan()
            ->whereHas('invoices', function ($q) use ($today) {
                $q->whereIn('status', ['unpaid', 'partial'])
                  ->where('invoice_number', 'not like', 'INV-MIG-%')
                  ->where('is_reseller_balance', false)
                  ->where('due_date', '<', $today);
            });
        $scopeCustomerArea($menunggakCustomerQuery);
        $applyCustomerFilter($menunggakCustomerQuery);
        $menunggakCustomersCount = $menunggakCustomerQuery->count();

        $nominalMenunggakQuery = Invoice::whereIn('status', ['unpaid', 'partial'])
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('is_reseller_balance', false)
            ->where('due_date', '<', $today)
            ->whereHas('customer', fn($c) => $c->excludeTerminatedAndPencabutan());
        $scopeInvoiceArea($nominalMenunggakQuery);
        $applyInvoiceCustomerFilter($nominalMenunggakQuery);
        $totalNominalMenunggak = (float) ($nominalMenunggakQuery
            ->selectRaw("COALESCE(SUM(CASE WHEN (invoices.amount - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = invoices.id AND p.status = 'verified'), 0)) > 0 THEN (invoices.amount - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = invoices.id AND p.status = 'verified'), 0)) ELSE 0 END), 0) as total_remaining")
            ->value('total_remaining') ?? 0);

        // Janji bayar (hanya pelanggan aktif/suspended non-pencabutan)
        $janjiBayarQuery = Invoice::whereIn('status', ['unpaid', 'partial'])
            ->where('invoice_number', 'not like', 'INV-MIG-%')
            ->where('is_reseller_balance', false)
            ->whereNotNull('promise_date')
            ->whereHas('customer', fn($c) => $c->excludeTerminatedAndPencabutan());
        $scopeInvoiceArea($janjiBayarQuery);
        $applyInvoiceCustomerFilter($janjiBayarQuery);

        $totalJanjiBayarCount = (clone $janjiBayarQuery)->count();
        $totalNominalJanjiBayar = (float) ((clone $janjiBayarQuery)
            ->selectRaw("COALESCE(SUM(CASE WHEN (invoices.amount - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = invoices.id AND p.status = 'verified'), 0)) > 0 THEN (invoices.amount - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id = invoices.id AND p.status = 'verified'), 0)) ELSE 0 END), 0) as total_remaining")
            ->value('total_remaining') ?? 0);
        $janjiTerlewatCount = (clone $janjiBayarQuery)->where('promise_date', '<', $today)->count();
        $janjiHariIniCount = (clone $janjiBayarQuery)->where('promise_date', '=', $today)->count();
        $janjiMendatangCount = (clone $janjiBayarQuery)->where('promise_date', '>', $today)->count();

        // Pelanggan Terisolir (Status suspended karena isolir tunggakan atau tanpa suspend_end, bukan pencabutan)
        $terisolirQuery = Customer::excludeTerminatedAndPencabutan()->where('status', 'suspended')->whereNull('suspend_end');
        $scopeCustomerArea($terisolirQuery);
        $applyCustomerFilter($terisolirQuery);
        $terisolirCount = $terisolirQuery->count();

        // Pelanggan Stop Sementara Murni (Cuti langganan resmi dengan suspend_end, bukan pencabutan)
        $stopSementaraCutiQuery = Customer::excludeTerminatedAndPencabutan()->where('status', 'suspended')->whereNotNull('suspend_end');
        $scopeCustomerArea($stopSementaraCutiQuery);
        $applyCustomerFilter($stopSementaraCutiQuery);
        $stopSementaraCutiCount = $stopSementaraCutiQuery->count();

        // Terisolir karena tunggakan tagihan (tidak termasuk pelanggan yang sedang cuti)
        $stopKarenaTunggakanQuery = Customer::excludeTerminatedAndPencabutan()->where('status', 'suspended')
            ->whereNull('suspend_end')
            ->where(function ($q) use ($today) {
                $q->whereNotNull('billing_isolated_at')
                  ->orWhereHas('invoices', function ($iq) use ($today) {
                      $iq->whereIn('status', ['unpaid', 'partial'])
                         ->where('invoice_number', 'not like', 'INV-MIG-%')
                         ->where('is_reseller_balance', false)
                         ->where('due_date', '<', $today);
                  });
            });
        $scopeCustomerArea($stopKarenaTunggakanQuery);
        $applyCustomerFilter($stopKarenaTunggakanQuery);
        $stopKarenaTunggakanCount = $stopKarenaTunggakanQuery->count();

        $stats = [
            'total_menunggak_count' => $menunggakCustomersCount,
            'total_nominal_menunggak' => $totalNominalMenunggak,
            'total_janji_bayar_count' => $totalJanjiBayarCount,
            'total_nominal_janji_bayar' => $totalNominalJanjiBayar,
            'janji_terlewat_count' => $janjiTerlewatCount,
            'janji_hari_ini_count' => $janjiHariIniCount,
            'janji_mendatang_count' => $janjiMendatangCount,
            'terisolir_count' => $terisolirCount,
            'stop_sementara_count' => $terisolirCount + $stopSementaraCutiCount,
            'stop_sementara_cuti_count' => $stopSementaraCutiCount,
            'stop_karena_tunggakan_count' => $stopKarenaTunggakanCount,
        ];

        // ── 2. DATA SESUAI TAB AKTIF ──────────────────────────────
        $items = null;

        if ($tab === 'janji_bayar') {
            // TAB: JANJI BAYAR
            $q = Invoice::with([
                'customer' => function ($c) {
                    $c->select('id', 'name', 'customer_code', 'phone', 'address', 'area_id', 'package_id', 'status');
                },
                'customer.areaModel:id,name',
                'customer.package:id,name,price',
            ])
            ->where('is_reseller_balance', false)
            ->whereIn('status', ['unpaid', 'partial'])
            ->whereNotNull('promise_date')
            ->whereHas('customer', fn($c) => $c->excludeTerminatedAndPencabutan());

            if ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', function ($c) use ($search) {
                            $c->where('name', 'like', "%{$search}%")
                              ->orWhere('customer_code', 'like', "%{$search}%")
                              ->orWhere('phone', 'like', "%{$search}%")
                              ->orWhere('address', 'like', "%{$search}%");
                        });
                });
            }

            if ($areaId) {
                $areaName = Area::find($areaId)?->name;
                $q->whereHas('customer', fn($c) => $c->where(fn($sub) => $sub->where('area_id', $areaId)->when($areaName, fn($s) => $s->orWhere('area', $areaName))));
            }

            if ($promiseFilter === 'today') {
                $q->where('promise_date', '=', $today);
            } elseif ($promiseFilter === 'overdue') {
                $q->where('promise_date', '<', $today);
            } elseif ($promiseFilter === 'upcoming') {
                $q->where('promise_date', '>', $today);
            }

            $scopeInvoiceArea($q);
            $items = $q->orderBy('promise_date', 'asc')->paginate(15)->withQueryString();

        } elseif ($tab === 'stop_sementara' || $tab === 'terisolir') {
            // TAB: PELANGGAN TERISOLIR & STOP SEMENTARA
            $q = Customer::with([
                'areaModel:id,name',
                'package:id,name,price',
            ])
            ->excludeTerminatedAndPencabutan()
            ->where('status', 'suspended')
            ->withCount(['invoices as unpaid_count' => function ($sub) {
                $sub->whereIn('status', ['unpaid', 'partial'])->where('invoice_number', 'not like', 'INV-MIG-%')->where('is_reseller_balance', false);
            }])
            ->withSum(['invoices as total_unpaid_amount' => function ($sub) {
                $sub->whereIn('status', ['unpaid', 'partial'])->where('invoice_number', 'not like', 'INV-MIG-%')->where('is_reseller_balance', false);
            }], 'amount');

            if ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                });
            }

            if ($areaId) {
                $areaName = Area::find($areaId)?->name;
                $q->where(fn($sub) => $sub->where('area_id', $areaId)->when($areaName, fn($s) => $s->orWhere('area', $areaName)));
            }

            if ($stopReason === 'tunggakan') {
                $q->where(function ($sub) use ($today) {
                    $sub->whereNotNull('billing_isolated_at')
                        ->orWhereHas('invoices', function ($iq) use ($today) {
                            $iq->whereIn('status', ['unpaid', 'partial'])
                               ->where('invoice_number', 'not like', 'INV-MIG-%')
                               ->where('is_reseller_balance', false)
                               ->where('due_date', '<', $today);
                        });
                });
            } elseif ($stopReason === 'manual' || $stopReason === 'cuti') {
                $q->whereNotNull('suspend_end');
            }

            $scopeCustomerArea($q);
            $items = $q->orderByDesc('updated_at')->paginate(15)->withQueryString();

        } else {
            // TAB: SERING MENUNGGAK (DEFAULT)
            $q = Customer::excludeTerminatedAndPencabutan()
            ->with([
                'areaModel:id,name',
                'package:id,name,price',
                'invoices' => function ($inv) {
                    $inv->whereIn('status', ['unpaid', 'partial'])
                        ->where('invoice_number', 'not like', 'INV-MIG-%')
                        ->where('is_reseller_balance', false)
                        ->orderBy('due_date', 'asc');
                }
            ])
            ->whereHas('invoices', function ($inv) use ($today) {
                $inv->whereIn('status', ['unpaid', 'partial'])
                    ->where('invoice_number', 'not like', 'INV-MIG-%')
                    ->where('is_reseller_balance', false)
                    ->where('due_date', '<', $today);
            })
            ->withCount(['invoices as unpaid_count' => function ($inv) {
                $inv->whereIn('status', ['unpaid', 'partial'])
                    ->where('invoice_number', 'not like', 'INV-MIG-%')
                    ->where('is_reseller_balance', false);
            }])
            ->withSum(['invoices as total_unpaid_amount' => function ($inv) {
                $inv->whereIn('status', ['unpaid', 'partial'])
                    ->where('invoice_number', 'not like', 'INV-MIG-%')
                    ->where('is_reseller_balance', false);
            }], 'amount');

            if ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('customer_code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                });
            }

            if ($areaId) {
                $areaName = Area::find($areaId)?->name;
                $q->where(fn($sub) => $sub->where('area_id', $areaId)->when($areaName, fn($s) => $s->orWhere('area', $areaName)));
            }

            if ($severity === '1_month') {
                $q->having('unpaid_count', '=', 1);
            } elseif ($severity === '2_months') {
                $q->having('unpaid_count', '=', 2);
            } elseif ($severity === '3_plus') {
                $q->having('unpaid_count', '>=', 3);
            }

            $scopeCustomerArea($q);

            // Urutkan dari jumlah tunggakan terbanyak, lalu total rupiah terbesar
            $items = $q->orderByDesc('unpaid_count')
                       ->orderByDesc('total_unpaid_amount')
                       ->paginate(15)
                       ->withQueryString();
        }

        // Master Area untuk Filter (scoped if restricted)
        $areas = $isAreaRestricted
            ? Area::whereIn('id', $userAreaIds)->orderBy('name')->get(['id', 'name'])
            : Area::orderBy('name')->get(['id', 'name']);

        // Data Perusahaan untuk Template WhatsApp (mendukung multi-company / kemitraan)
        $userCompany = auth()->user()?->company;
        $activeCompanyId = session('active_company_id');
        if ($activeCompanyId && $activeCompanyId !== 'all') {
            $userCompany = \App\Models\Company::find($activeCompanyId) ?: $userCompany;
        }

        $companyName = $userCompany ? ($userCompany->brand_name ?: $userCompany->name) : Setting::get('company_name', config('app.name', 'ISP Provider'));
        $companyPhone = $userCompany ? ($userCompany->phone ?: Setting::get('company_phone', '')) : Setting::get('company_phone', '');
        $paymentBanks = $userCompany ? json_decode($userCompany->getSetting('payment_banks', '[]') ?: '[]', true) : null;
        if (empty($paymentBanks)) {
            $paymentBanks = json_decode(Setting::get('payment_banks', '[]'), true) ?: [];
        }

        return Inertia::render('Monitoring/CustomerMonitoring', [
            'tab' => $tab,
            'items' => $items,
            'stats' => $stats,
            'areas' => $areas,
            'company' => [
                'name' => $companyName,
                'phone' => $companyPhone,
                'banks' => $paymentBanks,
            ],
            'filters' => [
                'search' => $search,
                'area_id' => $areaId,
                'severity' => $severity,
                'promise_filter' => $promiseFilter,
                'stop_reason' => $stopReason,
            ]
        ]);
    }

    /**
     * Buka Isolir / Aktifkan Kembali Layanan Pelanggan
     */
    public function unsuspend(Request $request, Customer $customer, RadiusService $radius)
    {
        if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_all_view_all')) {
            if (!in_array($customer->area_id, auth()->user()->getAccessibleAreaIds())) {
                return back()->with('error', 'Anda tidak memiliki hak akses untuk mengubah data pelanggan di area ini.');
            }
        }

        $request->validate([
            'promise_date' => 'nullable|date',
        ]);

        if (!empty($customer->suspend_end)) {
            $cutiBilling = app(\App\Services\CutiBillingService::class);
            $cutiBilling->resumeFromCuti($customer, now($cutiBilling->timezone()), auth()->user(), true);
            \App\Models\AuditLog::createLog('Lanjut Berlangganan (Selesai Cuti)', $customer, 'suspended', 'active', 'Menyelesaikan masa cuti melalui Monitoring Pelanggan');
            return back()->with('success', "Masa cuti untuk {$customer->name} ({$customer->customer_code}) selesai dan layanan diaktifkan kembali.");
        }

        $hasDue = app(\App\Services\BillingIsolationService::class)->hasDueBalance($customer);
        $promiseDate = $request->input('promise_date');
        $hasManualActiveCol = \Illuminate\Support\Facades\Schema::hasColumn('customers', 'billing_manual_active_at');

        if ($hasDue && ($promiseDate || !$hasManualActiveCol)) {
            $promiseDate = $promiseDate ?: now()->toDateString();
            Invoice::where('customer_id', $customer->id)
                ->where('is_reseller_balance', false)
                ->where('invoice_number', 'not like', 'INV-MIG-%')
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->update(['promise_date' => $promiseDate]);
        }

        $customer->update([
            'status' => 'active',
            'suspend_start' => null,
            'suspend_end' => null,
            'billing_isolated_at' => null,
            'billing_isolation_pending' => false,
        ]);
        if ($hasManualActiveCol) {
            $customer->forceFill(['billing_manual_active_at' => ($hasDue && !$promiseDate) ? now() : null])->saveQuietly();
        }

        try {
            $radius->syncCustomer($customer);
            $accounts = $radius->customerAccounts($customer);
            foreach (array_keys($accounts) as $username) {
                $radius->disconnect($username);
            }
        } catch (\Throwable $e) {
            \Log::warning('[RADIUS] Unsuspend sync error in CustomerMonitoring: ' . $e->getMessage());
        }

        $notes = 'Membuka isolir pelanggan';
        if ($hasDue && $promiseDate) {
            $notes .= " dengan dispensasi s/d {$promiseDate}";
        }
        \App\Models\AuditLog::createLog('Buka Isolir', $customer, 'suspended', 'active', $notes);

        $msg = "Layanan untuk {$customer->name} ({$customer->customer_code}) berhasil diaktifkan kembali.";
        if ($hasDue && $promiseDate) {
            $msg .= " Dispensasi janji bayar aktif hingga {$promiseDate}.";
        }

        return back()->with('success', $msg);
    }

    /**
     * Stop Sementara / Isolir Pelanggan
     */
    public function suspend(Request $request, Customer $customer, RadiusService $radius)
    {
        if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('customers_all_view_all')) {
            if (!in_array($customer->area_id, auth()->user()->getAccessibleAreaIds())) {
                return back()->with('error', 'Anda tidak memiliki hak akses untuk mengubah data pelanggan di area ini.');
            }
        }

        $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'notes' => 'nullable|string',
        ]);

        $startDate = $request->start_date ?: Carbon::today()->toDateString();

        if ($request->filled('end_date')) {
            app(\App\Services\CutiBillingService::class)->startOrUpdateCuti(
                $customer,
                $startDate,
                $request->end_date,
                $request->input('notes') ?: 'Stop Sementara / Cuti dari Monitoring Pelanggan',
                auth()->user(),
                true,
            );
            return back()->with('success', "Pelanggan {$customer->name} ({$customer->customer_code}) berhasil dijadwalkan Stop Sementara / Cuti ({$startDate} s/d {$request->end_date}).");
        }

        $customer->update([
            'status' => 'suspended',
            'suspend_start' => null,
            'suspend_end' => null,
            'billing_isolated_at' => now(),
            'billing_isolation_pending' => false,
        ]);

        try {
            $radius->syncCustomer($customer);
            $accounts = $radius->customerAccounts($customer);
            foreach (array_keys($accounts) as $username) {
                $radius->disconnect($username);
            }
        } catch (\Throwable $e) {
            \Log::warning('[RADIUS] Suspend sync error in CustomerMonitoring: ' . $e->getMessage());
        }

        return back()->with('success', "Pelanggan {$customer->name} ({$customer->customer_code}) berhasil di-Stop Sementara / Isolir.");
    }

    /**
     * Tetapkan / Perbarui Janji Bayar untuk Invoice
     */
    public function setPromise(Request $request, Invoice $invoice)
    {
        if (auth()->check() && !auth()->user()->hasRole('admin') && !auth()->user()->can('invoices_view_all')) {
            $invoice->loadMissing('customer');
            if ($invoice->customer && !in_array($invoice->customer->area_id, auth()->user()->getAccessibleAreaIds())) {
                return back()->with('error', 'Anda tidak memiliki hak akses untuk memproses invoice di area ini.');
            }
        }

        $request->validate([
            'promise_date' => 'required|date',
            'notes' => 'nullable|string',
            'promise_proof_photo' => 'nullable|image|max:10240',
            'promise_proof_photo_base64' => 'nullable|string',
            'remove_promise_proof_photo' => 'nullable|boolean',
        ]);

        $promiseDate = $request->promise_date;
        $customer = $invoice->customer;

        $photoPath = \App\Http\Controllers\InvoiceController::handlePromiseProofPhotoUpload($request, $invoice);
        $bulkUpdate = ['promise_date' => $promiseDate];
        if ($photoPath === '__REMOVE__') {
            $bulkUpdate['promise_proof_photo'] = null;
        } elseif (!empty($photoPath)) {
            $bulkUpdate['promise_proof_photo'] = $photoPath;
        }

        // Terapkan janji bayar ke SEMUA invoice overdue/unpaid milik pelanggan ini
        // agar tagihan bulan lain tidak memicu isolir ulang dalam 1 menit
        if ($customer) {
            Invoice::where('customer_id', $customer->id)
                ->where('is_reseller_balance', false)
                ->where('invoice_number', 'not like', 'INV-MIG-%')
                ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                ->update($bulkUpdate);
        } else {
            $invoice->update($bulkUpdate);
        }

        if ($request->notes) {
            $invoice->update([
                'notes' => $invoice->notes ? $invoice->notes . ' | ' . $request->notes : $request->notes,
            ]);
        }

        // Jika pelanggan sedang di-isolir dan admin mengatur janji bayar,
        // buka isolirnya sementara agar bisa beraktivitas hingga tanggal janji bayar
        if ($customer && $customer->status === 'suspended' && $request->boolean('auto_unsuspend', true)) {
            $customer->update([
                'status' => 'active',
                'suspend_start' => null,
                'suspend_end' => null,
                'billing_isolated_at' => null,
                'billing_isolation_pending' => false,
            ]);

            try {
                $radius = app(\App\Services\RadiusService::class);
                $radius->syncCustomer($customer);
                $accounts = $radius->customerAccounts($customer);
                foreach (array_keys($accounts) as $username) {
                    $radius->disconnect($username);
                }
            } catch (\Throwable $e) {
                \Log::warning('[RADIUS] Auto-unsuspend on setPromise error: ' . $e->getMessage());
            }

            \App\Models\AuditLog::createLog('Buka Isolir (Janji Bayar)', $customer, 'suspended', 'active', "Buka isolir otomatis s/d {$promiseDate} melalui penetapan janji bayar");
        }

        return back()->with('success', "Janji bayar untuk invoice {$invoice->invoice_number} berhasil disimpan dan diterapkan ke seluruh tagihan aktif pelanggan.");
    }

    /**
     * Cetak Surat Janji Bayar dari Monitoring Pelanggan
     */
    public function printPromise(Invoice $invoice)
    {
        return redirect()->route('invoices.print-promise', $invoice);
    }
}
