<?php

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MitraMonitoringController;
use App\Http\Controllers\NetworkTopologyController;
use App\Http\Controllers\OdcController;
use App\Http\Controllers\OdpController;
use App\Http\Controllers\OltController;
use App\Http\Controllers\OntController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\MaterialTransactionController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/ont-proxy.php';

/*
|--------------------------------------------------------------------------
| Web Routes - ISP Management System
|--------------------------------------------------------------------------
*/

// ── Public Routes (Tanpa Login) ─────────────────────────────────
Route::get('/paket-internet', [\App\Http\Controllers\PublicInternetPackageController::class, 'index'])
    ->middleware('throttle:60,1')->name('public.internet-packages');
// Verifikasi Keaslian ID Card & Surat Penunjukan Mitra Resmi (Scan QR Code)
Route::get('/verify-partner/{token}', [\App\Http\Controllers\ResellerClientController::class, 'verifyPartner'])
    ->name('partner.verify');
Route::get('/isolir', [\App\Http\Controllers\CustomerIsolationController::class, 'index'])
    ->middleware('throttle:20,1')
    ->name('customer.isolated');
Route::get('/pemberitahuan-isolir', [\App\Http\Controllers\CustomerIsolationController::class, 'index'])
    ->middleware('throttle:20,1')
    ->name('customer.isolated.alias');
Route::post('/customer/isolated-continue-login', [\App\Http\Controllers\CustomerIsolationController::class, 'continueLogin'])
    ->middleware('throttle:10,1')
    ->name('customer.isolated.continue');

Route::get('/public/check-bill', function (\Illuminate\Http\Request $request) {
    $rawQ = $request->input('q', '');
    $q = is_scalar($rawQ) ? trim((string) $rawQ) : '';
    if (mb_strlen($q) < 4) {
        return response()->json([
            'success' => false,
            'message' => 'Masukkan ID Pelanggan lengkap (mis. CUS-001234) atau Nomor WhatsApp lengkap (min. 8 digit).',
        ]);
    }

    $customer = \App\Http\Controllers\CustomerIsolationController::findCustomerByPublicQuery($q);

    if (!$customer) {
        return response()->json([
            'success' => false,
            'message' => 'Data pelanggan tidak ditemukan. Pastikan ID Pelanggan atau Nomor WhatsApp ditulis lengkap sesuai data terdaftar.',
        ]);
    }

    $isolationData = \App\Http\Controllers\CustomerIsolationController::getCustomerIsolationData($customer);

    return response()->json([
        'success' => true,
        'customer' => $isolationData['customer'],
        'invoices' => $isolationData['invoices'],
        'total_unpaid' => $isolationData['total_unpaid'],
        'banks' => $isolationData['banks'],
        'company_name' => $isolationData['company_name'],
        'company_phone' => $isolationData['company_phone'],
        'is_isolated' => $isolationData['customer']['is_isolated'],
    ]);
})->middleware('throttle:20,1')->name('public.check-bill');

// Feed JSONP Publik untuk Banner Slide Iklan pada Login Page Hotspot MikroTik (Live Auto-Sync via 1 baris Walled Garden)
Route::get('/public/hotspot-banners.js', [\App\Http\Controllers\HotspotLoginTemplateController::class, 'publicBannersJs'])
    ->middleware('throttle:120,1')
    ->name('public.hotspot-banners.js');

// Pembayaran Online Publik (dilindungi Laravel Temporary Signed URL, khusus tagihan pelanggan dari /isolir & cek tagihan)
Route::prefix('payment-gateway')->name('payment-gateway.')->middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('/public-pay/{invoice}', [\App\Http\Controllers\PaymentGatewayController::class, 'publicPay'])->whereNumber('invoice')->name('public-pay');
    Route::post('/public-checkout/{invoice}', [\App\Http\Controllers\PaymentGatewayController::class, 'publicCheckout'])->whereNumber('invoice')->name('public-checkout');
    Route::post('/public-check-status/{invoice}', [\App\Http\Controllers\PaymentGatewayController::class, 'publicCheckStatus'])->whereNumber('invoice')->name('public-check-status');
});

// Portal Beli Voucher Hotspot Mandiri (Tanpa Login, terhubung ke Captive Portal MikroTik)
Route::prefix('hotspot')->name('hotspot.')->middleware('throttle:45,1')->group(function () {
    Route::get('/beli', [\App\Http\Controllers\HotspotPortalController::class, 'index'])->name('buy');
    Route::post('/beli/checkout', [\App\Http\Controllers\HotspotPortalController::class, 'checkout'])->name('buy.checkout');
    Route::get('/beli/status/{orderNumber}', [\App\Http\Controllers\HotspotPortalController::class, 'status'])->name('buy.status');
    Route::post('/beli/simulate/{orderNumber}', [\App\Http\Controllers\HotspotPortalController::class, 'simulatePay'])->name('buy.simulate');
});

// ── Auth Routes (dari Laravel Breeze) ──────────────────────────
require __DIR__ . '/auth.php';

// ── Protected Routes ───────────────────────────────────────────
Route::middleware(['auth'])->group(function () {
    Route::post('/profile/toggle-duty', [\App\Http\Controllers\UserController::class, 'toggleDuty'])->name('profile.toggle-duty');
    Route::get('/profile/noc-preferences', [\App\Http\Controllers\UserController::class, 'getNocPreferences'])->name('profile.noc-preferences.get');
    Route::post('/profile/noc-preferences', [\App\Http\Controllers\UserController::class, 'updateNocPreferences'])->name('profile.noc-preferences.update');
    Route::post('/profile/password', [\App\Http\Controllers\UserController::class, 'updateOwnPassword'])
        ->middleware('throttle:6,1')
        ->name('profile.password.update');

    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::middleware(['company_module:dashboard_realtime'])->group(function () {
        Route::get('/dashboard/realtime', [DashboardController::class, 'realtime'])->name('dashboard.realtime');
        Route::get('/dashboard/realtime-api', [DashboardController::class, 'realtimeApi'])->name('dashboard.realtime-api');
    });
    Route::get('/mitra-monitoring', [MitraMonitoringController::class, 'index'])->name('mitra-monitoring.index');
    Route::get('/mitra-monitoring/api', [MitraMonitoringController::class, 'api'])->name('mitra-monitoring.api');
    Route::get('/mitra-monitoring/downtime', [MitraMonitoringController::class, 'downtime'])->name('mitra-monitoring.downtime');
    Route::get('/mitra-monitoring/alert-settings', [MitraMonitoringController::class, 'alertSettings'])->name('mitra-monitoring.alert-settings');
    Route::post('/mitra-monitoring/alert-settings', [MitraMonitoringController::class, 'saveAlertSettings'])->name('mitra-monitoring.alert-settings.save');
    Route::post('/mitra-monitoring/alert-test', [MitraMonitoringController::class, 'testAlert'])->name('mitra-monitoring.alert-test');
    Route::post('/mitra-monitoring/alert-test-mitra', [MitraMonitoringController::class, 'testMitraAlert'])->name('mitra-monitoring.alert-test-mitra');
    Route::get('/mitra-monitoring/alert-wa-groups', [MitraMonitoringController::class, 'waGroups'])->name('mitra-monitoring.alert-wa-groups');
    Route::post('/mitra-monitoring/alert-tg-discover', [MitraMonitoringController::class, 'tgDiscoverChats'])->name('mitra-monitoring.alert-tg-discover');
    Route::get('/mitra-monitoring/nas/{nasId}/interfaces', [MitraMonitoringController::class, 'interfaces'])
        ->whereNumber('nasId')
        ->name('mitra-monitoring.nas-interfaces');
    Route::get('/dashboard/search-customer', [DashboardController::class, 'searchCustomer'])->name('dashboard.search-customer');
    Route::get('/dashboard/quick-lookup', [DashboardController::class, 'quickLookup'])->name('dashboard.quick-lookup');
    Route::post('/dashboard/vouchers/delete-expired', [DashboardController::class, 'deleteExpiredVouchers'])
        ->middleware(['permission:vouchers_delete|vouchers_free_delete'])
        ->name('dashboard.vouchers.delete-expired');
    Route::post('/dashboard/vouchers/{voucher}/delete', [DashboardController::class, 'deleteSingleVoucher'])
        ->middleware(['permission:vouchers_delete|vouchers_free_delete'])
        ->name('dashboard.vouchers.delete-single');


    // Switch kembali ke panel Admin / Staf untuk admin atau staf yang sedang login di portal mitra/pelanggan
    Route::get('/switch-portal/staff', function (\Illuminate\Http\Request $request) {
        $user = auth()->user();
        $staffRoles = [
            'admin', 'super admin', 'superadmin', 'super-admin', 'owner mitra',
            'dispatcher', 'auditor', 'management', 'manager',
            'noc', 'teknisi', 'teknisi-2', 'teknisi tim serbu', 'tim serbu', 'maintenance', 'kepala teknisi',
            'cs', 'admin cs', 'admin/cs', 'admin / cs',
            'finance', 'keuangan', 'hrd', 'hrd & finance',
            'collector', 'kolektor', 'kolektor & sales',
            'operator', 'sales', 'staff', 'karyawan', 'aktivator',
        ];
        $userRole = strtolower(trim((string) ($user?->role ?? '')));
        $allowed = $user && (
            $user->isAdmin()
            || in_array($userRole, $staffRoles, true)
            || (method_exists($user, 'hasAnyRole') && $user->hasAnyRole($staffRoles))
            || \App\Services\AffiliateService::isInternalEmployee($user)
        );
        if (!$allowed) {
            abort(403);
        }
        $request->session()->put('login_portal', 'staff');
        return redirect()->route('dashboard');
    })->name('switch-portal.staff');

    // Client Area (Reseller)
    Route::middleware(['company_module:resellers', 'role:reseller|biller|customer|admin|super admin|superadmin'])->prefix('client-area')->name('client-area.')->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\ResellerClientController::class, 'dashboard'])->name('dashboard');
        Route::get('/billing', [\App\Http\Controllers\ResellerClientController::class, 'billing'])->name('billing');
        Route::get('/biller', [\App\Http\Controllers\ResellerClientController::class, 'biller'])->name('biller');
        Route::get('/biller/search-customer', [\App\Http\Controllers\ResellerClientController::class, 'searchCustomer'])->name('biller.search-customer');
        Route::post('/biller/pay/{invoice}', [\App\Http\Controllers\ResellerClientController::class, 'payCustomerInvoice'])->name('biller.pay');
        Route::post('/generate-vouchers', [\App\Http\Controllers\ResellerClientController::class, 'generateVouchers'])->name('generate-vouchers');
        Route::post('/update-outlet', [\App\Http\Controllers\ResellerClientController::class, 'updateOutlet'])->name('update-outlet');
        Route::post('/top-up-balance', [\App\Http\Controllers\PaymentGatewayController::class, 'topUpReseller'])->name('top-up-balance');
        Route::post('/transfer-balance', [\App\Http\Controllers\ResellerClientController::class, 'transferBalance'])->name('transfer-balance');
        Route::post('/register-downline', [\App\Http\Controllers\ResellerClientController::class, 'registerDownline'])->middleware('throttle:20,1')->name('register-downline');
        Route::get('/tutorial-voucher/download', [\App\Http\Controllers\ResellerClientController::class, 'downloadVoucherTutorial'])->name('tutorial-voucher.download');
        Route::get('/appointment-letter/print', [\App\Http\Controllers\ResellerClientController::class, 'printAppointmentLetter'])->name('appointment-letter.print');
    });

    // Customer Area (Pelanggan)
    Route::middleware(['company_module:customer_portal', 'role:customer|pelanggan|reseller|biller|admin|super admin|superadmin|super-admin|dispatcher|auditor|management'])->prefix('my')->name('customer-area.')->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\CustomerAreaController::class, 'dashboard'])->name('dashboard');
        Route::get('/billing', [\App\Http\Controllers\CustomerAreaController::class, 'billing'])->name('billing');
        Route::get('/billing/{invoice}/print', [\App\Http\Controllers\CustomerAreaController::class, 'printInvoice'])->whereNumber('invoice')->name('billing.print');
        Route::post('/billing/transfer-proof', [\App\Http\Controllers\CustomerAreaController::class, 'storeTransferProof'])
            ->middleware('throttle:10,1')
            ->name('transfer-proof.store');
        Route::get('/hotspot-credentials/check', [\App\Http\Controllers\CustomerAreaController::class, 'checkHotspotUsername'])
            ->middleware('throttle:30,1')
            ->name('hotspot-credentials.check');
        Route::post('/hotspot-credentials', [\App\Http\Controllers\CustomerAreaController::class, 'updateHotspotCredentials'])
            ->middleware('throttle:10,1')
            ->name('hotspot-credentials.update');
        Route::get('/tutorial/download', [\App\Http\Controllers\CustomerAreaController::class, 'downloadTutorial'])->name('tutorial.download');
        Route::get('/tutorial-booking/download', [\App\Http\Controllers\CustomerAreaController::class, 'downloadBookingTutorial'])->name('tutorial-booking.download');
        Route::get('/subscription-terms', [\App\Http\Controllers\CustomerAreaController::class, 'subscriptionTerms'])->name('subscription-terms');
    });

    // Payment Gateway (Pelanggan & Reseller)
    Route::prefix('payment-gateway')->name('payment-gateway.')->middleware(['throttle:30,1'])->group(function () {
        Route::post('/checkout', [\App\Http\Controllers\PaymentGatewayController::class, 'checkout'])->name('checkout');
        Route::get('/pay/{invoice}', [\App\Http\Controllers\PaymentGatewayController::class, 'pay'])->whereNumber('invoice')->name('pay');
        Route::post('/check-status/{invoice}', [\App\Http\Controllers\PaymentGatewayController::class, 'checkStatus'])->whereNumber('invoice')->name('check-status');
        Route::post('/simulate/{invoice}', [\App\Http\Controllers\PaymentGatewayController::class, 'simulateSuccess'])->whereNumber('invoice')->name('simulate');
        Route::get('/status/{invoice}', [\App\Http\Controllers\PaymentGatewayController::class, 'pay'])->whereNumber('invoice')->name('status');
    });

    // ── Data Customers ─────────────────────────────────────────
    Route::middleware(['company_module:customers'])->prefix('customers')->name('customers.')->missing(function (\Illuminate\Http\Request $request) {
        return redirect()->route('customers.index')->with('error', 'Pelanggan tidak ditemukan atau sudah dihapus dari sistem.');
    })->group(function () {
        Route::get('/booking', [CustomerController::class, 'booking'])->name('booking');
        Route::get('/survey', [CustomerController::class, 'survey'])->name('survey');
        Route::get('/installed', [CustomerController::class, 'installed'])->name('installed');
        Route::get('/activation', [CustomerController::class, 'activation'])->name('activation');
        Route::get('/active', [CustomerController::class, 'active'])->name('active');
        Route::get('/categories', [CustomerController::class, 'categoriesRedirect'])->name('categories');
        Route::get('/paid', [CustomerController::class, 'paid'])->name('paid');
        Route::get('/berbayar', [CustomerController::class, 'paid'])->name('berbayar');
        Route::get('/gratis', [CustomerController::class, 'gratis'])->name('gratis');
        Route::get('/free-home', [CustomerController::class, 'freeHome'])->name('free-home');
        Route::post('/{customer}/toggle-service-status', [CustomerController::class, 'toggleServiceStatus'])->name('toggle-service-status');
        Route::get('/isolir', [CustomerController::class, 'isolir'])->middleware('permission:menu_customers_all|menu_customers_isolir')->name('isolir');
        Route::get('/connections', [CustomerController::class, 'connections'])->name('connections');
        Route::get('/connections/bulk-kick-targets', [CustomerController::class, 'bulkKickTargets'])->name('connections.bulk-kick-targets');
        Route::get('/connections/bulk-offline-wa-targets', [CustomerController::class, 'bulkOfflineWaTargets'])->name('connections.bulk-offline-wa-targets');
        Route::post('/connections/bulk-offline-wa-send', [CustomerController::class, 'sendBulkOfflineWa'])->name('connections.bulk-offline-wa-send');
        Route::get('/online', [CustomerController::class, 'connections'])->name('online');
        Route::get('/offline', [CustomerController::class, 'connections'])->name('offline');
        Route::get('/canceled', [CustomerController::class, 'canceled'])->name('canceled');
        Route::get('/terminated', [CustomerController::class, 'terminated'])->name('terminated');

        // Aksi Pelanggan Stop Permanen
        Route::post('/{customer}/terminate', [CustomerController::class, 'terminate'])->name('terminate');
        Route::post('/{customer}/reactivate', [CustomerController::class, 'reactivate'])->name('reactivate');
        Route::post('/{customer}/pull-ont', [CustomerController::class, 'pullOnt'])->name('pull-ont');
        Route::post('/{customer}/write-off-invoices', [CustomerController::class, 'writeOffInvoices'])->name('write-off-invoices');
        Route::get('/{customer}/print-termination', [CustomerController::class, 'printTermination'])->name('print-termination');
        Route::get('/{customer}/print-booking', [CustomerController::class, 'printBooking'])->name('print-booking');
        Route::get('/{customer}/print-psb', [CustomerController::class, 'printPsb'])->name('print-psb');
        Route::post('/{customer}/confirm-psb-payment', [CustomerController::class, 'confirmPsbPayment'])->name('confirm-psb-payment');
        Route::post('/{customer}/update-psb-status', [CustomerController::class, 'updatePsbStatus'])->name('update-psb-status');

        // Syarat & Ketentuan Berlangganan & Tanda Tangan Digital
        Route::get('/{customer}/agreements/current', [\App\Http\Controllers\SubscriptionTermsController::class, 'getCustomerAgreementData'])->name('agreements.current');
        Route::post('/{customer}/agreements', [\App\Http\Controllers\SubscriptionTermsController::class, 'storeCustomerAgreement'])->name('agreements.store');
        Route::post('/{customer}/suspend', [CustomerController::class, 'suspend'])->name('suspend');
        Route::post('/{customer}/unsuspend', [CustomerController::class, 'unsuspend'])->name('unsuspend');
        Route::post('/{customer}/connection-access', [CustomerController::class, 'connectionAccess'])->name('connection-access');

        // Assign ONT ke pelanggan
        Route::post('/{customer}/assign-ont', [CustomerController::class, 'assignOnt'])
            ->name('assign-ont');

        // Buat Akun Pelanggan (Login)
        Route::post('/{customer}/create-account', [CustomerController::class, 'createAccount'])
            ->name('create-account');

        // Reset Password Akun Pelanggan
        Route::post('/{customer}/reset-password', [CustomerController::class, 'resetPassword'])
            ->name('reset-password');

        // Kirim Info Portal Client Area, WiFi, Hotspot & Layanan via WhatsApp
        Route::post('/{customer}/send-portal-wa', [CustomerController::class, 'sendPortalInfoWa'])
            ->name('send-portal-wa');

        // Kirim Pesan WhatsApp Status Koneksi / Gangguan ke Pelanggan (dari halaman Status Koneksi)
        Route::post('/{customer}/send-connection-wa', [CustomerController::class, 'sendConnectionStatusWa'])
            ->name('send-connection-wa');
            
        // Jadwalkan Pasang
        Route::post('/{customer}/assign-install', [CustomerController::class, 'assignInstall'])
            ->name('assign-install');

        // Notifikasi WhatsApp Teknisi Instalasi
        Route::post('/{customer}/notify-technician-wa', [CustomerController::class, 'notifyTechnicianInstallationWa'])
            ->name('notify-technician-wa');
            
        // Audit Instalasi
        Route::post('/{customer}/audit', [CustomerController::class, 'audit'])
            ->name('audit');
            
        // Aktivasi Pelanggan
        Route::post('/{customer}/activate', [CustomerController::class, 'activate'])
            ->name('activate');
            
        // Jadwalkan Survey
        Route::post('/{customer}/assign-survey', [CustomerController::class, 'assignSurvey'])
            ->name('assign-survey');

        // Reschedule Survey
        Route::post('/{customer}/reschedule-survey', [CustomerController::class, 'rescheduleSurvey'])
            ->name('reschedule-survey');
            
        // Minta Jadwal Survey
        Route::post('/{customer}/request-survey', [CustomerController::class, 'requestSurvey'])
            ->name('request-survey');
            
        // Simpan Hasil Survey
        Route::post('/{customer}/store-survey', [CustomerController::class, 'storeSurvey'])
            ->name('store-survey');
            
        // Edit Hasil Survey
        Route::post('/{customer}/update-survey', [CustomerController::class, 'updateSurvey'])
            ->name('update-survey');

        // Rollback hasil survey ke tahap pengisian laporan
        Route::post('/{customer}/rollback-survey', [CustomerController::class, 'rollbackSurvey'])
            ->name('rollback-survey');
            
        // Pindah ke tahap Instalasi
        Route::post('/{customer}/mark-installing', [CustomerController::class, 'markInstalling'])
            ->name('mark-installing');
            
        // Batalkan Booking
        Route::post('/{customer}/cancel', [CustomerController::class, 'cancel'])
            ->name('cancel');

        // Pulihkan Pelanggan Dibatalkan (Kembalikan ke Booking)
        Route::post('/{customer}/restore', [CustomerController::class, 'restore'])
            ->name('restore');

        // Pulihkan Massal Pelanggan Dibatalkan
        Route::post('/bulk-restore', [CustomerController::class, 'bulkRestore'])
            ->name('bulk-restore');
            
        // Update ONT via Ajax
        Route::post('/{customer}/update-ont-inline', [CustomerController::class, 'updateOntInline'])
            ->name('update-ont-inline');
        Route::post('/{customer}/material-request', [CustomerController::class, 'requestMaterial'])
            ->name('material-request');
            
        // Lifecycle inline edit routes (Booking, Jadwal Survey, Survey, Jadwal Pasang, Instalasi, Aktivasi)
        Route::post('/{customer}/update-booking-inline', [CustomerController::class, 'updateBookingInline'])->name('update-booking-inline');
        Route::post('/{customer}/update-survey-schedule', [CustomerController::class, 'updateSurveySchedule'])->name('update-survey-schedule');
        Route::post('/{customer}/update-survey-report', [CustomerController::class, 'updateSurveyReport'])->name('update-survey-report');
        Route::post('/{customer}/update-installation-schedule', [CustomerController::class, 'updateInstallationSchedule'])->name('update-installation-schedule');
        Route::post('/{customer}/update-installation-report', [CustomerController::class, 'updateInstallationReport'])->name('update-installation-report');
        Route::post('/{customer}/update-activation', [CustomerController::class, 'updateActivation'])->name('update-activation');
        Route::post('/{customer}/quick-update', [CustomerController::class, 'quickUpdate'])->name('quick-update');
            
        // Update Pelanggan POST
        Route::post('/{customer}/update', [CustomerController::class, 'update'])
            ->name('update.post');
            
        // Hapus Pelanggan POST
        Route::post('/{customer}/delete', [CustomerController::class, 'destroy'])
            ->name('destroy.post');
            
        // Hapus Semua Data Booking POST
        Route::post('/bulk-destroy', [CustomerController::class, 'bulkDestroy'])
            ->name('bulk-destroy');
    });
    // ── Dokumen Perjanjian Syarat & Ketentuan Berlangganan (Cetak) ────────
    Route::get('/agreements/{agreement}/print', [\App\Http\Controllers\SubscriptionTermsController::class, 'printAgreement'])->name('agreements.print');
    Route::get('/customers/agreements/{agreement}/print', function ($agreement) {
        return redirect()->route('agreements.print', $agreement);
    });

    Route::middleware(['company_module:customers'])->group(function () {
        Route::resource('customers', CustomerController::class)->missing(function (\Illuminate\Http\Request $request) {
            return redirect()->route('customers.index')->with('error', 'Pelanggan tidak ditemukan atau sudah dihapus dari sistem.');
        });
    });

    // ── Infrastruktur Jaringan & OSP (Module: network) ────────
    Route::middleware(['company_module:network|network_data|radar_tikor'])->group(function () {
        // Data OLT
        Route::middleware(['permission:menu_network_olt'])->group(function () {
            Route::get('olts/create', fn () => redirect()->route('olts.index', ['create' => 1]))->name('olts.create');
            Route::post('olts/bulk-destroy', [OltController::class, 'bulkDestroy'])->name('olts.bulk-destroy');
            Route::resource('olts', OltController::class)->except(['create', 'edit']);
            Route::post('olts/{olt}/update', [OltController::class, 'update'])->name('olts.update.post');
            Route::post('olts/{olt}/delete', [OltController::class, 'destroy'])->name('olts.destroy.post');
        });

        Route::middleware(['permission:menu_network_odc'])->group(function () {
            Route::get('odcs/create', fn () => redirect()->route('odcs.index', ['create' => 1]))->name('odcs.create');
            Route::post('odcs/bulk-destroy', [OdcController::class, 'bulkDestroy'])->name('odcs.bulk-destroy');
            Route::resource('odcs', OdcController::class)->except(['create', 'edit']);
            Route::post('odcs/{odc}/update', [OdcController::class, 'update'])->name('odcs.update.post');
            Route::post('odcs/{odc}/delete', [OdcController::class, 'destroy'])->name('odcs.destroy.post');
        });

        Route::middleware(['permission:menu_network_odp|menu_network_map|menu_network_capacity|menu_customers_survey|menu_customers_installed|menu_customers_activation'])->group(function () {
            Route::get('odps/create', fn () => redirect()->route('odps.index', ['create' => 1]))->name('odps.create');
            Route::post('odps/bulk-destroy', [OdpController::class, 'bulkDestroy'])->name('odps.bulk-destroy');
            Route::resource('odps', OdpController::class)->except(['create', 'edit']);
            Route::post('odps/{odp}/update', [OdpController::class, 'update'])->name('odps.update.post');
            Route::post('odps/{odp}/delete', [OdpController::class, 'destroy'])->name('odps.destroy.post');
        });

        // Monitoring Kapasitas ODC & ODP
        Route::middleware(['permission:menu_network_capacity|menu_network_odc|menu_network_odp|menu_customers_booking'])->get('network/capacity-monitoring', [\App\Http\Controllers\CapacityMonitoringController::class, 'index'])->name('network.capacity-monitoring');

        // Helper PPPoE & Hotspot Credential Generator/Checker (WAJIB sebelum resource onts/{ont} agar tidak tertangkap sebagai ID ONT)
        Route::middleware(['company_module:customers|network|network_data|vouchers', 'permission:menu_network_ont|menu_customers_installed|menu_customers_activation|menu_customers_booking|menu_customers_active|customers_active_edit|menu_customers_all|customers_all_edit|customers_activation_activate|menu_vouchers'])->group(function () {
            Route::get('onts/generate-pppoe', [OntController::class, 'generatePppoe'])->name('onts.generate-pppoe');
            Route::get('onts/check-pppoe-user', [OntController::class, 'checkPppoeUser'])->name('onts.check-pppoe-user');
            Route::get('onts/check-hotspot-user', [OntController::class, 'checkHotspotUser'])->name('onts.check-hotspot-user');
        });

        Route::middleware(['permission:menu_network_ont|menu_customers_installed|menu_customers_activation'])->group(function () {
            Route::post('onts/update-pppoe-settings', [OntController::class, 'updatePppoeSettings'])->name('onts.update-pppoe-settings');
            Route::post('onts/bulk-destroy', [OntController::class, 'bulkDestroy'])->name('onts.bulk-destroy');
            Route::resource('onts', OntController::class)->except(['create', 'edit'])->whereNumber('ont');
            Route::post('onts/{ont}/update', [OntController::class, 'update'])->whereNumber('ont')->name('onts.update.post');
            Route::post('onts/{ont}/delete', [OntController::class, 'destroy'])->whereNumber('ont')->name('onts.destroy.post');
        });
        Route::middleware(['permission:menu_network_find_onu'])->get('find-onu', [OntController::class, 'findOnu'])->name('find-onu.index');
    });

    // Smart GIS Map & Topologi Jaringan (Tersedia untuk modul network, network_data, dan radar_tikor)
    Route::middleware(['company_module:network|network_data|radar_tikor'])->group(function () {
        // Smart GIS Network & Customer Map with Routing
        Route::middleware(['permission:menu_network_map|menu_customers_booking|menu_customers_survey'])->group(function () {
            Route::get('network-map', [\App\Http\Controllers\NetworkMapController::class, 'index'])->name('network-map.index');
            Route::get('network-map/connections', [\App\Http\Controllers\NetworkMapController::class, 'connections'])->name('network-map.connections');
            Route::post('network-map/route', [\App\Http\Controllers\NetworkMapController::class, 'calculateRoute'])->name('network-map.route');
            Route::post('network-map/nearby-odps', [\App\Http\Controllers\NetworkMapController::class, 'findNearbyOdps'])->name('network-map.nearby-odps');
        });

        // Network Topology
        Route::middleware(['permission:menu_network_topology|menu_network_data'])->group(function () {
            Route::get('network-topology', [NetworkTopologyController::class, 'index'])->name('network-topology.index');
        });
    });

    // Rollout Pembangunan ODC & ODP (Khusus Modul network penuh)
    Route::middleware(['company_module:network'])->group(function () {

        // Rollout & Penugasan Pembangunan ODC & ODP
        Route::middleware(['permission:menu_infrastructure_work_orders|menu_network_odc|menu_network_odp'])->prefix('infrastructure/work-orders')->name('infrastructure.work-orders.')->group(function () {
            Route::get('/', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'index'])->name('index');
            Route::get('/create', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'create'])->name('create');
            Route::get('/api/bom', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'getBOM'])->name('bom');
            Route::post('/', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'store'])->name('store');
            Route::get('/{workOrder}', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'show'])->name('show');
            Route::match(['put', 'patch'], '/{workOrder}', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'update'])->name('update');
            Route::match(['put', 'post'], '/{workOrder}/update-materials', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'updateMaterials'])->name('update-materials');
            Route::post('/{workOrder}/reschedule', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'reschedule'])->name('reschedule');
            Route::get('/{workOrder}/print-surat-jalan', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'printSuratJalan'])->name('print-surat-jalan');
            Route::post('/{workOrder}/approve-material', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'approveMaterial'])->name('approve-material');
            Route::post('/{workOrder}/start-work', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'startWork'])->name('start-work');
            Route::post('/{workOrder}/submit-report', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'submitReport'])->name('submit-report');
            Route::post('/{workOrder}/request-material', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'requestMaterial'])->name('request-material');
            Route::post('/{workOrder}/material-requests/{materialRequest}/approve', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'approveMaterialRequest'])->name('material-requests.approve');
            Route::post('/{workOrder}/material-requests/{materialRequest}/reject', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'rejectMaterialRequest'])->name('material-requests.reject');
            Route::post('/{workOrder}/approve', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'approve'])->name('approve');
            Route::post('/{workOrder}/reject', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'reject'])->name('reject');
            Route::post('/{workOrder}/upload-photo', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'uploadPhoto'])->name('upload-photo');
            Route::delete('/{workOrder}', [\App\Http\Controllers\InfrastructureWorkOrderController::class, 'destroy'])->name('destroy');
        });

        // Progress Terpadu Rollout Pembangunan ODC & ODP (Khusus Manajemen / Infrastruktur / NOC / Maintenance)
        Route::middleware(['permission:menu_rollout_progress'])->group(function () {
            Route::get('/infrastructure/rollout-progress', [\App\Http\Controllers\RolloutProgressController::class, 'index'])->name('infrastructure.rollout-progress.index');
            Route::post('/infrastructure/rollout-progress/send-wa', [\App\Http\Controllers\RolloutProgressController::class, 'sendWa'])->name('infrastructure.rollout-progress.send-wa');
            Route::get('/operational/rollout-progress', [\App\Http\Controllers\RolloutProgressController::class, 'index'])->name('operational.rollout-progress.index');
            Route::post('/operational/rollout-progress/send-wa', [\App\Http\Controllers\RolloutProgressController::class, 'sendWa'])->name('operational.rollout-progress.send-wa');
        });
    });

    // ── Radar Tikor (Pemetaan Koordinat & Rute Lapangan — Independen dari FTTH OSP) ──
    Route::middleware(['company_module:radar_tikor', 'permission:menu_network_radar|menu_network_map'])->group(function () {
        Route::get('network-radar', [\App\Http\Controllers\NetworkRadarController::class, 'index'])->name('network-radar.index');
        Route::post('network-radar/nearby', [\App\Http\Controllers\NetworkRadarController::class, 'nearby'])->name('network-radar.nearby');
        Route::post('network-radar/route', [\App\Http\Controllers\NetworkRadarController::class, 'calculateRoute'])->name('network-radar.route');
    });

    // ── Data Jaringan & Cabut Perangkat (Independen dari FTTH OSP) ──
    Route::middleware(['company_module:network_data', 'permission:menu_network_data|menu_network_data_terminated'])->group(function () {
        Route::get('/network-data', [\App\Http\Controllers\NetworkDataController::class, 'index'])->name('network-data.index');
        Route::get('/network-data/terminated', [\App\Http\Controllers\NetworkDataController::class, 'terminated'])->name('network-data.terminated');
    });

    Route::middleware(['company_module:materials'])->group(function () {
        Route::resource('materials', MaterialController::class)->except(['create', 'show', 'edit']);
    });
    Route::post('employees/bulk-destroy', [\App\Http\Controllers\EmployeeController::class, 'bulkDestroy'])->name('employees.bulk-destroy');
    Route::post('employees/{employee}/resign', [\App\Http\Controllers\EmployeeController::class, 'resign'])->name('employees.resign');
    Route::post('employees/{employee}/reactivate', [\App\Http\Controllers\EmployeeController::class, 'reactivate'])->name('employees.reactivate');
    Route::resource('employees', \App\Http\Controllers\EmployeeController::class)->except(['create', 'edit']);
    Route::post('employees/{employee}/update', [\App\Http\Controllers\EmployeeController::class, 'update'])->name('employees.update.post');
    Route::post('employees/{employee}/delete', [\App\Http\Controllers\EmployeeController::class, 'destroy'])->name('employees.destroy.post');

    // ── Surat Keputusan (SK) Mutasi Pegawai, Pindah Area & Perubahan Gaji (Khusus HRD & Finance) ──
    Route::middleware(['role_or_permission:admin|super admin|hrd & finance|menu_hr_mutations|hr_mutations_create|hr_mutations_print'])->group(function () {
        Route::get('employee-mutations', [\App\Http\Controllers\EmployeeMutationController::class, 'index'])->name('employee-mutations.index');
        Route::post('employee-mutations', [\App\Http\Controllers\EmployeeMutationController::class, 'store'])->name('employee-mutations.store');
        Route::match(['put', 'post'], 'employee-mutations/{employeeMutation}/update', [\App\Http\Controllers\EmployeeMutationController::class, 'update'])->name('employee-mutations.update');
        Route::match(['delete', 'post'], 'employee-mutations/{employeeMutation}/delete', [\App\Http\Controllers\EmployeeMutationController::class, 'destroy'])->name('employee-mutations.destroy');
        Route::get('employee-mutations/{employeeMutation}/print', [\App\Http\Controllers\EmployeeMutationController::class, 'print'])->name('employee-mutations.print');
        Route::post('employee-mutations/{employeeMutation}/signature', [\App\Http\Controllers\EmployeeMutationController::class, 'saveSignature'])->name('employee-mutations.signature');
    });
    Route::middleware(['permission:menu_hr_positions|hr_positions_create|hr_positions_edit|hr_positions_delete'])->group(function () {
        Route::resource('positions', \App\Http\Controllers\PositionController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::post('positions/{position}/update', [\App\Http\Controllers\PositionController::class, 'update'])->name('positions.update.post');
        Route::post('positions/{position}/delete', [\App\Http\Controllers\PositionController::class, 'destroy'])->name('positions.destroy.post');
    });
    Route::resource('shifts', \App\Http\Controllers\ShiftController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('shifts/{shift}/update', [\App\Http\Controllers\ShiftController::class, 'update'])->name('shifts.update.post');
    Route::post('shifts/{shift}/delete', [\App\Http\Controllers\ShiftController::class, 'destroy'])->name('shifts.destroy.post');
    Route::post('shifts/{shift}/assign', [\App\Http\Controllers\ShiftController::class, 'assignEmployees'])->name('shifts.assign');

    // Pantauan Lokasi & Keaktifan Karyawan (Live GPS Tracking)
    Route::post('/employee-locations/ping', [\App\Http\Controllers\EmployeeLocationController::class, 'ping'])->name('employee-locations.ping');
    Route::post('/employee-locations/ping-offline', [\App\Http\Controllers\EmployeeLocationController::class, 'pingOffline'])->name('employee-locations.ping-offline');
    Route::get('/employee-locations', [\App\Http\Controllers\EmployeeLocationController::class, 'index'])->name('employee-locations.index');
    Route::get('/employee-locations/live-data', [\App\Http\Controllers\EmployeeLocationController::class, 'liveData'])->name('employee-locations.live-data');

    Route::middleware(['company_module:attendance'])->group(function () {
        // Jadwal Kerja & Roster Shift
        Route::get('work-schedules/technician-availability', [\App\Http\Controllers\WorkScheduleController::class, 'technicianAvailability'])->name('work-schedules.technician-availability');
    Route::get('work-schedules', [\App\Http\Controllers\WorkScheduleController::class, 'index'])->name('work-schedules.index');
    Route::post('work-schedules/save-batch', [\App\Http\Controllers\WorkScheduleController::class, 'saveBatch'])->name('work-schedules.save-batch');
    Route::post('work-schedules/generate', [\App\Http\Controllers\WorkScheduleController::class, 'generate'])->name('work-schedules.generate');
    Route::post('work-schedules/continue-previous-month', [\App\Http\Controllers\WorkScheduleController::class, 'continuePreviousMonth'])->name('work-schedules.continue-previous-month');
    Route::post('work-schedules/copy-month', [\App\Http\Controllers\WorkScheduleController::class, 'copyMonth'])->name('work-schedules.copy-month');
    Route::post('work-schedules/reset-month', [\App\Http\Controllers\WorkScheduleController::class, 'resetMonth'])->name('work-schedules.reset-month');
    Route::post('work-schedules/patterns', [\App\Http\Controllers\WorkScheduleController::class, 'storePattern'])->name('work-schedules.patterns.store');
    Route::delete('work-schedules/patterns/{id}', [\App\Http\Controllers\WorkScheduleController::class, 'destroyPattern'])->name('work-schedules.patterns.destroy');
    Route::post('work-schedules/quick-shift', [\App\Http\Controllers\WorkScheduleController::class, 'quickStoreShift'])->name('work-schedules.quick-shift');

    // Absensi Karyawan (Selfie, GPS Radius & Sinkronisasi)
    Route::get('attendances', [\App\Http\Controllers\AttendanceController::class, 'index'])->name('attendances.index');
    Route::post('attendances/clock-in', [\App\Http\Controllers\AttendanceController::class, 'clockIn'])->name('attendances.clock-in');
    Route::post('attendances/clock-out', [\App\Http\Controllers\AttendanceController::class, 'clockOut'])->name('attendances.clock-out');
    Route::post('attendances/quick-assign-shift', [\App\Http\Controllers\AttendanceController::class, 'quickAssignShift'])->name('attendances.quick-assign-shift');
    Route::post('attendances/update-location', [\App\Http\Controllers\AttendanceController::class, 'updateAreaLocation'])->name('attendances.update-location');
    Route::post('attendances/admin-store', [\App\Http\Controllers\AttendanceController::class, 'adminStoreAttendance'])->name('attendances.admin.store');
    Route::post('attendances/sync-payroll', [\App\Http\Controllers\AttendanceController::class, 'syncToPayroll'])->name('attendances.sync-payroll');
    Route::delete('attendances/{attendance}', [\App\Http\Controllers\AttendanceController::class, 'destroy'])->name('attendances.destroy');

    // ── Input Manual Izin, Sakit & Alpha (Khusus HRD & Finance - Bukan Manager) ──
    Route::middleware(['role_or_permission:admin|super admin|hrd|finance|hrd & finance|menu_attendance_leaves'])->group(function () {
        Route::get('attendance-leaves', [\App\Http\Controllers\AttendanceLeaveController::class, 'index'])->name('attendance-leaves.index');
        Route::post('attendance-leaves', [\App\Http\Controllers\AttendanceLeaveController::class, 'store'])->name('attendance-leaves.store');
        Route::post('attendance-leaves/sync-payroll', [\App\Http\Controllers\AttendanceLeaveController::class, 'syncPayroll'])->name('attendance-leaves.sync-payroll');
        Route::delete('attendance-leaves/{attendanceLeave}', [\App\Http\Controllers\AttendanceLeaveController::class, 'destroy'])->name('attendance-leaves.destroy');
    });

    // Laporan Absensi Karyawan
    Route::get('attendance-reports', [\App\Http\Controllers\AttendanceReportController::class, 'index'])->name('attendance-reports.index');
    Route::get('attendance-reports/export', [\App\Http\Controllers\AttendanceReportController::class, 'export'])->name('attendance-reports.export');
    Route::get('attendance-reports/print', [\App\Http\Controllers\AttendanceReportController::class, 'print'])->name('attendance-reports.print');
    Route::post('attendance-reports/sync-payroll', [\App\Http\Controllers\AttendanceReportController::class, 'syncToPayroll'])->name('attendance-reports.sync-payroll');
    Route::delete('attendance-reports/log/{attendance}', [\App\Http\Controllers\AttendanceReportController::class, 'destroyLog'])->name('attendance-reports.destroy-log');
    Route::delete('attendance-reports/employee/{employee}', [\App\Http\Controllers\AttendanceReportController::class, 'destroyEmployeeRecap'])->name('attendance-reports.destroy-employee');

    // Absen Tim Khusus (Absensi Lapangan, Tanpa Radius, Grup & Potongan)
    Route::get('absen-khusus', [\App\Http\Controllers\SpecialAttendanceController::class, 'index'])->name('special-attendances.index');
    Route::post('absen-khusus/clock-in', [\App\Http\Controllers\SpecialAttendanceController::class, 'clockIn'])->name('special-attendances.clock-in');
    Route::post('absen-khusus/clock-out', [\App\Http\Controllers\SpecialAttendanceController::class, 'clockOut'])->name('special-attendances.clock-out');
    Route::post('absen-khusus/teams', [\App\Http\Controllers\SpecialAttendanceController::class, 'storeTeam'])->name('special-attendances.teams.store');
    Route::put('absen-khusus/teams/{team}', [\App\Http\Controllers\SpecialAttendanceController::class, 'updateTeam'])->name('special-attendances.teams.update');
    Route::delete('absen-khusus/teams/{team}', [\App\Http\Controllers\SpecialAttendanceController::class, 'destroyTeam'])->name('special-attendances.teams.destroy');
    Route::post('absen-khusus/admin-store', [\App\Http\Controllers\SpecialAttendanceController::class, 'adminStoreAttendance'])->name('special-attendances.admin.store');
    Route::delete('absen-khusus/attendances/{attendance}', [\App\Http\Controllers\SpecialAttendanceController::class, 'adminDeleteAttendance'])->name('special-attendances.admin.destroy');
    Route::post('absen-khusus/sync-payroll', [\App\Http\Controllers\SpecialAttendanceController::class, 'syncToPayroll'])->name('special-attendances.sync-payroll');

    // Absen Tugas Luar (Pengganti Absen Masuk & Pulang Reguler)
    Route::get('absen-tugas-luar', [\App\Http\Controllers\FieldDutyController::class, 'index'])->name('field-duties.index');
    Route::post('absen-tugas-luar', [\App\Http\Controllers\FieldDutyController::class, 'store'])->name('field-duties.store');
    Route::post('absen-tugas-luar/settings', [\App\Http\Controllers\FieldDutyController::class, 'updateSettings'])->name('field-duties.settings.update');
    Route::post('absen-tugas-luar/bulk-delete', [\App\Http\Controllers\FieldDutyController::class, 'bulkDestroy'])->name('field-duties.bulk-delete');
    Route::post('absen-tugas-luar/{fieldDuty}/check-in', [\App\Http\Controllers\FieldDutyController::class, 'checkIn'])->name('field-duties.check-in');
    Route::post('absen-tugas-luar/{fieldDuty}/check-out', [\App\Http\Controllers\FieldDutyController::class, 'checkOut'])->name('field-duties.check-out');
    Route::delete('absen-tugas-luar/{fieldDuty}', [\App\Http\Controllers\FieldDutyController::class, 'destroy'])->name('field-duties.destroy');
        Route::post('absen-tugas-luar/import', [\App\Http\Controllers\FieldDutyController::class, 'import'])->name('field-duties.import');
    });

    // Absen Terbaik (Papan Peringkat Kedisiplinan & Reward Juara — Modul Fleksibel Mandiri)
    Route::middleware(['company_module:best_attendance'])->group(function () {
        Route::get('absen-terbaik', [\App\Http\Controllers\BestAttendanceController::class, 'index'])->name('best-attendances.index');
        Route::get('absen-terbaik/employee-detail/{employee}', [\App\Http\Controllers\BestAttendanceController::class, 'employeeDetail'])->name('best-attendances.employee-detail');
        Route::post('absen-terbaik/sync-payroll', [\App\Http\Controllers\BestAttendanceController::class, 'syncPayroll'])->name('best-attendances.sync-payroll');
    });
    Route::middleware(['company_module:materials'])->group(function () {
        Route::post('materials/bulk-destroy', [MaterialController::class, 'bulkDestroy'])->name('materials.bulk-destroy');
        Route::post('materials/{material}/update', [MaterialController::class, 'update'])->name('materials.update.post');
        Route::post('materials/{material}/add-stock', [MaterialController::class, 'addStock'])->name('materials.add-stock');
        Route::post('materials/{material}/send-to-ont', [MaterialController::class, 'sendToOnt'])->name('materials.send-to-ont');
        Route::post('materials/{material}/delete', [MaterialController::class, 'destroy'])->name('materials.destroy.post');
    });

    // FTTH Mapping
    Route::middleware(['company_module:network', 'permission:menu_ftth|ftth_manage'])->group(function () {
        Route::get('ftth', [\App\Http\Controllers\FtthController::class, 'index'])->name('ftth.index');
        Route::get('ftth/api/map-data', [\App\Http\Controllers\FtthController::class, 'mapData'])->name('ftth.map-data');
        Route::get('ftth/{design}', [\App\Http\Controllers\FtthController::class, 'show'])->name('ftth.show');
        Route::post('ftth', [\App\Http\Controllers\FtthController::class, 'store'])->name('ftth.store');
        Route::post('ftth/{design}/update', [\App\Http\Controllers\FtthController::class, 'update'])->name('ftth.update.post');
        Route::post('ftth/{design}/review', [\App\Http\Controllers\FtthController::class, 'submitReview'])->name('ftth.submit-review');
        Route::get('ftth/{design}/export', [\App\Http\Controllers\FtthController::class, 'exportPdf'])->name('ftth.export');
        Route::post('ftth/{design}/delete', [\App\Http\Controllers\FtthController::class, 'destroy'])->name('ftth.destroy.post');
        Route::post('ftth/cable-routes', [\App\Http\Controllers\FtthController::class, 'storeCableRoute'])->name('ftth.cable-routes.store');
        Route::post('ftth/devices', [\App\Http\Controllers\FtthController::class, 'storeDevice'])->name('ftth.devices.store');
        Route::post('ftth/devices/{device}/position', [\App\Http\Controllers\FtthController::class, 'updateDevicePosition'])->name('ftth.devices.position');
    });

    Route::middleware(['company_module:materials'])->group(function () {
        Route::post('material-transactions/bulk-destroy', [MaterialTransactionController::class, 'bulkDestroy'])->name('material-transactions.bulk-destroy');
    Route::resource('material-transactions', MaterialTransactionController::class)->except(['destroy']);
    Route::post('material-transactions/{item}/register-ont', [MaterialTransactionController::class, 'registerOnt'])->name('material-transactions.register-ont');
    Route::post('material-transactions/{item}/reset-ont', [MaterialTransactionController::class, 'resetOnt'])->name('material-transactions.reset-ont');
    Route::post('material-transactions/{material_transaction}/delete', [MaterialTransactionController::class, 'destroy'])->name('material-transactions.destroy');
    Route::post('material-transactions/{material_transaction}/approve', [MaterialTransactionController::class, 'approveReturn'])->name('material-transactions.approve');
    Route::post('material-transactions/{material_transaction}/reject', [MaterialTransactionController::class, 'rejectReturn'])->name('material-transactions.reject');

    Route::get('material-mutations', [\App\Http\Controllers\MaterialMutationController::class, 'index'])->name('material-mutations.index');

    // ── INVENTORY & LOGISTIK (NEW SYSTEM) ─────────────────────
    Route::middleware(['permission:menu_products|products_create|products_edit|products_delete|menu_materials'])->group(function () {
        Route::get('produk/check-duplicate', [\App\Http\Controllers\ProductController::class, 'checkDuplicate'])->name('produk.check-duplicate');
        Route::resource('produk', \App\Http\Controllers\ProductController::class)->except(['create', 'edit']);
    });
    Route::middleware(['permission:menu_purchase_orders|purchase_orders_create|purchase_orders_send_ont|menu_materials'])->group(function () {
        Route::get('order-toko/{id}/print', [\App\Http\Controllers\PurchaseOrderController::class, 'print'])->name('order-toko.print');
        Route::resource('order-toko', \App\Http\Controllers\PurchaseOrderController::class)->except(['create', 'show', 'edit']);
        Route::post('order-toko/{id}/send-ont', [\App\Http\Controllers\PurchaseOrderController::class, 'sendOnt'])->name('order-toko.send-ont');
    });
    Route::middleware(['permission:menu_material_transactions|menu_materials|material_transactions_create|materials_add_stock'])->group(function () {
        Route::resource('stok-in-out', \App\Http\Controllers\StockInOutController::class)->only(['index', 'store', 'destroy']);
    });
    Route::middleware(['permission:menu_warehouse_stocks|warehouse_stocks_edit|warehouse_stocks_delete|menu_materials'])->group(function () {
        Route::get('warehouse-stocks/print', [\App\Http\Controllers\WarehouseStockController::class, 'print'])->name('warehouse-stocks.print');
        Route::get('warehouse-stocks', [\App\Http\Controllers\WarehouseStockController::class, 'index'])->name('warehouse-stocks.index');
        Route::delete('warehouse-stocks/{id}', [\App\Http\Controllers\WarehouseStockController::class, 'destroy'])->name('warehouse-stocks.destroy');
    });

    // ── Serah Terima & Request Material Lapangan ───────────────
    Route::middleware(['permission:menu_material_handovers|material_handover_btn_create_return|material_handover_btn_create_request|material_handover_btn_receive|material_handover_btn_approve_request|material_handover_btn_reject_handover|material_handover_btn_reject_request'])->group(function () {
        Route::get('material-handovers', [\App\Http\Controllers\MaterialHandoverController::class, 'index'])->name('material-handovers.index');
        Route::put('material-handovers/{transaction}', [\App\Http\Controllers\MaterialHandoverController::class, 'update'])->name('material-handovers.update');
        Route::post('material-handovers/{transaction}/receive', [\App\Http\Controllers\MaterialHandoverController::class, 'receive'])->name('material-handovers.receive');
        Route::post('material-handovers/{transaction}/reject-handover', [\App\Http\Controllers\MaterialHandoverController::class, 'rejectHandover'])->name('material-handovers.reject-handover');
        Route::post('material-handovers/return', [\App\Http\Controllers\MaterialHandoverController::class, 'storeReturn'])->name('material-handovers.store-return');
        Route::post('material-handovers/request', [\App\Http\Controllers\MaterialHandoverController::class, 'storeRequest'])->name('material-handovers.store-request');
        Route::post('material-handovers/{transaction}/approve-request', [\App\Http\Controllers\MaterialHandoverController::class, 'approveRequest'])->name('material-handovers.approve-request');
        Route::post('material-handovers/{transaction}/reject-request', [\App\Http\Controllers\MaterialHandoverController::class, 'rejectRequest'])->name('material-handovers.reject-request');
            Route::post('material-handovers/dismantles/{dismantle}/receive', [\App\Http\Controllers\MaterialHandoverController::class, 'receiveDismantle'])->name('material-handovers.receive-dismantle');
        });
    });

    // ── Vouchers & Profil Voucher ─────────────────────────────
    Route::middleware(['company_module:vouchers'])->group(function () {
        Route::middleware(['permission:menu_vouchers_profiles'])->group(function () {
        Route::get('/vouchers/profiles', [\App\Http\Controllers\VoucherProfileController::class, 'index'])->name('vouchers.profiles.index');
        Route::post('/vouchers/profiles', [\App\Http\Controllers\VoucherProfileController::class, 'store'])->name('vouchers.profiles.store');
        Route::post('/vouchers/profiles/sync-all', [\App\Http\Controllers\VoucherProfileController::class, 'syncAll'])->name('vouchers.profiles.sync-all');
        Route::post('/vouchers/profiles/{voucherProfile}/sync', [\App\Http\Controllers\VoucherProfileController::class, 'syncSingle'])->name('vouchers.profiles.sync');
        Route::post('/vouchers/profiles/{voucherProfile}/update', [\App\Http\Controllers\VoucherProfileController::class, 'update'])->name('vouchers.profiles.update.post');
        Route::post('/vouchers/profiles/{voucherProfile}/delete', [\App\Http\Controllers\VoucherProfileController::class, 'destroy'])->name('vouchers.profiles.destroy.post');
    });

    Route::get('/vouchers/free', [\App\Http\Controllers\VoucherController::class, 'free'])->name('vouchers.free');
    Route::post('/vouchers/free/customers/sync-all', [\App\Http\Controllers\VoucherController::class, 'syncAllFreeCustomers'])->name('vouchers.free.customers.sync-all');
    Route::post('/vouchers/free/customer/{customer}', [\App\Http\Controllers\VoucherController::class, 'generateForCustomer'])->name('vouchers.free.customer');
    Route::post('/vouchers/free/customer/{customer}/disconnect', [\App\Http\Controllers\VoucherController::class, 'disconnectCustomerFreeHotspot'])->name('vouchers.free.customer.disconnect');
    Route::post('/vouchers/free/clean-expired', [\App\Http\Controllers\VoucherController::class, 'cleanExpiredFree'])->name('vouchers.free.clean-expired');
    Route::post('/vouchers/free/check-expired', [\App\Http\Controllers\VoucherController::class, 'checkExpiredNow'])->name('vouchers.free.check-expired');
    Route::post('/vouchers/free/{voucher}/disconnect', [\App\Http\Controllers\VoucherController::class, 'disconnectFreeSession'])->name('vouchers.free.disconnect');
    Route::post('/vouchers/free/{voucher}/reset-mac', [\App\Http\Controllers\VoucherController::class, 'resetFreeMac'])->name('vouchers.free.reset-mac');
    Route::post('/vouchers/free/{voucher}/update', [\App\Http\Controllers\VoucherController::class, 'updateFree'])->name('vouchers.free.update');
    Route::get('/vouchers', [\App\Http\Controllers\VoucherController::class, 'index'])->name('vouchers.index');
    Route::get('/vouchers/online', [\App\Http\Controllers\VoucherController::class, 'online'])->name('vouchers.online');
    Route::get('/vouchers/offline', [\App\Http\Controllers\VoucherController::class, 'offline'])->name('vouchers.offline');
    Route::get('/vouchers/expired', [\App\Http\Controllers\VoucherController::class, 'expired'])->name('vouchers.expired');
    Route::get('/vouchers/print', [\App\Http\Controllers\VoucherController::class, 'print'])->name('vouchers.print');
    Route::post('/vouchers', [\App\Http\Controllers\VoucherController::class, 'store'])->name('vouchers.store');
    Route::post('/vouchers/{voucher}/toggle-status', [\App\Http\Controllers\VoucherController::class, 'toggleStatus'])->name('vouchers.toggle-status');
    Route::post('/vouchers/{voucher}/kick', [\App\Http\Controllers\VoucherController::class, 'kickSession'])->middleware('throttle:30,1')->name('vouchers.kick');
    Route::post('/vouchers/{voucher}/renew', [\App\Http\Controllers\VoucherController::class, 'renew'])->middleware('throttle:30,1')->name('vouchers.renew');
    Route::post('/vouchers/{voucher}/settle-kasbon', [\App\Http\Controllers\VoucherController::class, 'settleKasbon'])->middleware('throttle:30,1')->name('vouchers.settle-kasbon');
    Route::post('/vouchers/bulk-settle-kasbon', [\App\Http\Controllers\VoucherController::class, 'bulkSettleKasbon'])->middleware('throttle:30,1')->name('vouchers.bulk-settle-kasbon');
    Route::post('/vouchers/{voucher}/expire', [\App\Http\Controllers\VoucherController::class, 'forceExpire'])->name('vouchers.force-expire');
    Route::post('/vouchers/bulk-destroy', [\App\Http\Controllers\VoucherController::class, 'bulkDestroy'])->name('vouchers.bulk-destroy');
    Route::post('/vouchers/{voucher}/assign-buyer', [\App\Http\Controllers\VoucherController::class, 'assignBuyer'])->name('vouchers.assign-buyer');
        Route::post('/vouchers/{voucher}/delete', [\App\Http\Controllers\VoucherController::class, 'destroy'])->name('vouchers.destroy.post');
    });

    // ── Reseller Voucher ───────────────────────────────────────
    Route::middleware(['company_module:resellers'])->group(function () {
        Route::middleware(['permission:menu_resellers'])->group(function () {
        Route::resource('resellers', \App\Http\Controllers\ResellerController::class)->except(['create', 'show', 'edit']);
        Route::post('/resellers/{reseller}/update', [\App\Http\Controllers\ResellerController::class, 'update'])->name('resellers.update.post');
        Route::post('/resellers/{reseller}/delete', [\App\Http\Controllers\ResellerController::class, 'destroy'])->name('resellers.destroy.post');
        Route::post('/resellers/{reseller}/create-account', [\App\Http\Controllers\ResellerController::class, 'createAccount'])->name('resellers.create-account');
        Route::post('/resellers/{reseller}/reset-password', [\App\Http\Controllers\ResellerController::class, 'resetPassword'])->name('resellers.reset-password');
        Route::post('/resellers/{reseller}/toggle-tier', [\App\Http\Controllers\ResellerController::class, 'toggleTier'])->name('resellers.toggle-tier');
        Route::post('/resellers/{reseller}/send-portal-wa', [\App\Http\Controllers\ResellerController::class, 'sendPortalCredentialsWa'])->name('resellers.send-portal-wa');
    });
    
    // ── Reseller Requests (Riwayat & Top Up Saldo) ──────────────
    Route::middleware(['permission:menu_reseller_requests|resellers_balance_approve'])->group(function () {
        Route::get('/reseller-requests', [\App\Http\Controllers\ResellerBalanceRequestController::class, 'index'])->name('reseller-requests.index');
        Route::post('/reseller-requests', [\App\Http\Controllers\ResellerBalanceRequestController::class, 'store'])->name('reseller-requests.store');
        Route::put('/reseller-requests/{balanceRequest}', [\App\Http\Controllers\ResellerBalanceRequestController::class, 'update'])->name('reseller-requests.update');
        Route::delete('/reseller-requests/{balanceRequest}', [\App\Http\Controllers\ResellerBalanceRequestController::class, 'destroy'])->name('reseller-requests.destroy');
        Route::post('/reseller-requests/{balanceRequest}/approve', [\App\Http\Controllers\ResellerBalanceRequestController::class, 'approve'])->name('reseller-requests.approve');
        Route::post('/reseller-requests/{balanceRequest}/reject', [\App\Http\Controllers\ResellerBalanceRequestController::class, 'reject'])->name('reseller-requests.reject');
        Route::put('/reseller-transactions/{transaction}', [\App\Http\Controllers\ResellerBalanceRequestController::class, 'updateTransaction'])->name('reseller-transactions.update');
        Route::delete('/reseller-transactions/{transaction}', [\App\Http\Controllers\ResellerBalanceRequestController::class, 'destroyTransaction'])->name('reseller-transactions.destroy');
    });

    // ── Reseller Billing (Penagihan Kasbon) ──────────────────────
    Route::middleware(['permission:menu_reseller_billing|resellers_billing_collect'])->group(function () {
        Route::get('/reseller-billing', [\App\Http\Controllers\ResellerBillingController::class, 'index'])->name('reseller-billing.index');
        Route::get('/reseller-billing/print', [\App\Http\Controllers\ResellerBillingController::class, 'printList'])->name('reseller-billing.print');
        Route::get('/reseller-billing/reseller/{reseller}/print', [\App\Http\Controllers\ResellerBillingController::class, 'printReseller'])->name('reseller-billing.print-reseller');
        Route::post('/reseller-billing/reseller/{reseller}/settle-consignment', [\App\Http\Controllers\ResellerBillingController::class, 'settleConsignment'])->name('reseller-billing.settle-consignment');
        Route::get('/reseller-billing/{invoice}/print', [\App\Http\Controllers\ResellerBillingController::class, 'printInvoice'])->name('reseller-billing.print-invoice');
        Route::post('/reseller-billing/{invoice}/collect', [\App\Http\Controllers\ResellerBillingController::class, 'collect'])->name('reseller-billing.collect');
        Route::post('/reseller-billing/{invoice}/promise', [\App\Http\Controllers\ResellerBillingController::class, 'promise'])->name('reseller-billing.promise');
        Route::post('/reseller-billing/{invoice}/rollback', [\App\Http\Controllers\ResellerBillingController::class, 'rollback'])->name('reseller-billing.rollback');
        Route::delete('/reseller-billing/{invoice}', [\App\Http\Controllers\ResellerBillingController::class, 'destroy'])->name('reseller-billing.destroy');
    });
    
    // ── Reseller Settlements (Pelunasan Kasbon & Konsinyasi) ─────
    Route::middleware(['permission:menu_reseller_settlements'])->group(function () {
        Route::get('/reseller-settlements', [\App\Http\Controllers\ResellerBillingController::class, 'settlements'])->name('reseller-settlements.index');
        Route::post('/reseller-settlements/{payment}/approve', [\App\Http\Controllers\ResellerBillingController::class, 'approve'])->name('reseller-settlements.approve');
        Route::post('/reseller-settlements/{payment}/cancel', [\App\Http\Controllers\ResellerBillingController::class, 'cancel'])->name('reseller-settlements.cancel');
        Route::post('/reseller-settlements/consignment/{settlement}/approve', [\App\Http\Controllers\ResellerBillingController::class, 'approveConsignment'])->name('reseller-settlements.consignment.approve');
        Route::post('/reseller-settlements/consignment/{settlement}/cancel', [\App\Http\Controllers\ResellerBillingController::class, 'cancelConsignment'])->name('reseller-settlements.consignment.cancel');
    });

    // ── Reseller Reports (Laporan Keuangan Reseller) ─────────────
    Route::middleware(['permission:menu_reseller_reports'])->group(function () {
        Route::get('/reseller-reports', [\App\Http\Controllers\ResellerReportController::class, 'index'])->name('reseller-reports.index');
    });

    // ── Monitoring Penjualan Voucher per Reseller ────────────────
    Route::middleware(['permission:menu_reseller_voucher_sales'])->group(function () {
        Route::get('/reseller-voucher-sales', [\App\Http\Controllers\ResellerVoucherSalesController::class, 'index'])->name('reseller-voucher-sales.index');
        Route::get('/reseller-voucher-sales/{reseller}/detail', [\App\Http\Controllers\ResellerVoucherSalesController::class, 'detail'])->name('reseller-voucher-sales.detail');
        Route::post('/reseller-voucher-sales/{reseller}/settle-consignment', [\App\Http\Controllers\ResellerVoucherSalesController::class, 'settleConsignment'])->name('reseller-voucher-sales.settle-consignment');
        });
    });

    // ── Catat & Hapus Pengeluaran & Pemasukan (Buku Kas & Laporan Keuangan) ──
    Route::middleware(['permission:menu_financial_reports|menu_reseller_reports'])->group(function () {
        Route::post('/expenses', [\App\Http\Controllers\ExpenseController::class, 'store'])->name('expenses.store');
        Route::delete('/expenses/{expense}', [\App\Http\Controllers\ExpenseController::class, 'destroy'])->name('expenses.destroy');
        Route::post('/incomes', [\App\Http\Controllers\IncomeController::class, 'store'])->name('incomes.store');
        Route::delete('/incomes/{income}', [\App\Http\Controllers\IncomeController::class, 'destroy'])->name('incomes.destroy');
    });


    // ── Pengguna & Hak Akses ───────────────────────────────────
    Route::middleware(['permission:menu_users'])->group(function () {
        Route::resource('users', \App\Http\Controllers\UserController::class)->except(['create', 'show', 'edit']);
        Route::post('users/{user}/update', [\App\Http\Controllers\UserController::class, 'update'])->name('users.update.post');
        Route::post('users/{user}/delete', [\App\Http\Controllers\UserController::class, 'destroy'])->name('users.destroy.post');
        Route::post('users/{user}/toggle', [\App\Http\Controllers\UserController::class, 'toggleActive'])->name('users.toggle');
        Route::post('users/{user}/toggle-duty', [\App\Http\Controllers\UserController::class, 'toggleUserDuty'])->name('users.toggle-duty');
    });

    // ── Billing & Keuangan ─────────────────────────────────────
    Route::middleware(['company_module:billing', 'permission:menu_invoices'])->group(function () {
        Route::post('invoices/{invoice}/pay', [\App\Http\Controllers\InvoiceController::class, 'pay'])->name('invoices.pay');
        Route::post('invoices/{invoice}/rollback', [\App\Http\Controllers\InvoiceController::class, 'rollback'])->name('invoices.rollback');
        Route::post('invoices/{invoice}/promise', [\App\Http\Controllers\InvoiceController::class, 'promise'])->name('invoices.promise');
        Route::post('invoices/{invoice}/stop-sementara', [\App\Http\Controllers\InvoiceController::class, 'stopSementara'])->name('invoices.stop-sementara');
        Route::post('invoices/{invoice}/lanjutkan-langganan', [\App\Http\Controllers\InvoiceController::class, 'lanjutkanLangganan'])->name('invoices.lanjutkan-langganan');
        Route::post('invoices/{invoice}/stop-permanen', [\App\Http\Controllers\InvoiceController::class, 'stopPermanen'])->name('invoices.stop-permanen');
        Route::post('invoices/{invoice}/change-package', [\App\Http\Controllers\InvoiceController::class, 'changePackage'])->name('invoices.change-package');
        Route::get('invoices/export', [\App\Http\Controllers\InvoiceController::class, 'export'])->name('invoices.export');
        Route::get('invoices/print-list', [\App\Http\Controllers\InvoiceController::class, 'printList'])->name('invoices.print-list');
        Route::get('invoices/smart-issue/preview', [\App\Http\Controllers\InvoiceController::class, 'smartIssuePreview'])->name('invoices.smart-issue.preview');
        Route::post('invoices/smart-issue/store', [\App\Http\Controllers\InvoiceController::class, 'smartIssueStore'])->name('invoices.smart-issue.store');
        Route::get('invoices/{invoice}/print', [\App\Http\Controllers\InvoiceController::class, 'print'])->name('invoices.print');
        Route::get('invoices/{invoice}/print-promise', [\App\Http\Controllers\InvoiceController::class, 'printPromise'])->name('invoices.print-promise');
        Route::post('invoices/{invoice}/promise-signature', [\App\Http\Controllers\InvoiceController::class, 'savePromiseSignature'])->name('invoices.promise-signature');
        Route::resource('invoices', \App\Http\Controllers\InvoiceController::class)->only(['index', 'update', 'destroy']);
    });

    // ── Invoice Proyek & Kerjasama B2B (Khusus HRD, Finance & Admin) ───
    Route::middleware(['company_module:billing', 'role_or_permission:admin|super admin|hrd|finance|menu_project_invoices'])->group(function () {
        Route::get('/project-invoices', [\App\Http\Controllers\ProjectInvoiceController::class, 'index'])->name('project-invoices.index');
        Route::post('/project-invoices', [\App\Http\Controllers\ProjectInvoiceController::class, 'store'])->name('project-invoices.store');
        Route::put('/project-invoices/{id}', [\App\Http\Controllers\ProjectInvoiceController::class, 'update'])->name('project-invoices.update');
        Route::delete('/project-invoices/{id}', [\App\Http\Controllers\ProjectInvoiceController::class, 'destroy'])->name('project-invoices.destroy');
        Route::post('/project-invoices/{id}/payment', [\App\Http\Controllers\ProjectInvoiceController::class, 'recordPayment'])->name('project-invoices.payment');
        Route::get('/project-invoices/{id}/print', [\App\Http\Controllers\ProjectInvoiceController::class, 'printInvoice'])->name('project-invoices.print');
        Route::get('/project-invoices/{id}/receipt', [\App\Http\Controllers\ProjectInvoiceController::class, 'printReceipt'])->name('project-invoices.receipt');
    });
    
    // ── Monitoring Belum Bayar Per Area / Wilayah & Rekapitulasi All Area ──────
    Route::middleware(['company_module:customers|billing', 'permission:menu_monitoring_area'])->group(function () {
        Route::get('/monitoring-area', [\App\Http\Controllers\AreaMonitoringController::class, 'index'])->name('monitoring-area.index');
        Route::get('/monitoring-area/customers', [\App\Http\Controllers\AreaMonitoringController::class, 'customers'])->name('monitoring-area.customers');
        Route::get('/monitoring-area/export', [\App\Http\Controllers\AreaMonitoringController::class, 'export'])->name('monitoring-area.export');
    });

    // ── Monitoring Kinerja Teknisi (Penanganan Gangguan & Pemasangan Instalasi) ──
    Route::middleware(['company_module:tickets|customers', 'permission:menu_monitoring_teknisi|menu_customers_installed'])->group(function () {
        Route::get('/monitoring-teknisi', [\App\Http\Controllers\TechnicianMonitoringController::class, 'index'])->name('technician-monitoring.index');
        Route::get('/monitoring-teknisi/detail/{technician}', [\App\Http\Controllers\TechnicianMonitoringController::class, 'technicianDetail'])->name('technician-monitoring.detail');
    });

    // ── Progress Harian Operasional ──
    Route::middleware(['company_module:tickets', 'permission:menu_operational_progress|operational_progress_view|menu_chronic_monitoring|chronic_monitoring_schedule_maintenance'])->group(function () {
        Route::get('/operational/daily-progress', [\App\Http\Controllers\OperationalDailyProgressController::class, 'index'])->name('operational.daily-progress.index');
        Route::post('/operational/daily-progress/send-wa', [\App\Http\Controllers\OperationalDailyProgressController::class, 'sendWa'])->name('operational.daily-progress.send-wa');
    });

    // ── Pemeliharaan Jalur (ODP / ODC) ──
    Route::middleware(['company_module:tickets|network|network_data', 'permission:menu_network_maintenance|network_maintenance_update|menu_chronic_monitoring|chronic_monitoring_schedule_maintenance'])->group(function () {
        Route::get('/operational/network-maintenance', [\App\Http\Controllers\NetworkMaintenanceController::class, 'index'])->name('operational.network-maintenance.index');
        Route::post('/operational/network-maintenance', [\App\Http\Controllers\NetworkMaintenanceController::class, 'store'])->name('operational.network-maintenance.store');
        Route::post('/operational/network-maintenance/{maintenance}/quick-update', [\App\Http\Controllers\NetworkMaintenanceController::class, 'quickUpdate'])->name('operational.network-maintenance.quick-update');
        Route::delete('/operational/network-maintenance/{maintenance}', [\App\Http\Controllers\NetworkMaintenanceController::class, 'destroy'])->name('operational.network-maintenance.destroy');
        Route::get('/operational/network-maintenance/assets', [\App\Http\Controllers\NetworkMaintenanceController::class, 'getAssets'])->name('operational.network-maintenance.assets');
    });

    // ── Monitoring Rawan Gangguan (Pelanggan & Jalur) + Kunjungan Sosialisasi ──
    Route::middleware(['company_module:tickets', 'role_or_permission:admin|super admin|menu_chronic_monitoring'])->prefix('operational/chronic-monitoring')->name('operational.chronic-monitoring.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ChronicMonitoringController::class, 'index'])->name('index');
        Route::get('/export', [\App\Http\Controllers\ChronicMonitoringController::class, 'exportReport'])->name('export');
        Route::get('/visits/{visit}/spk', [\App\Http\Controllers\ChronicMonitoringController::class, 'exportVisitSpk'])->name('visits.spk');
        Route::post('/visits', [\App\Http\Controllers\ChronicMonitoringController::class, 'storeVisit'])->middleware('role_or_permission:admin|super admin|chronic_socialization_manage|menu_chronic_monitoring')->name('visits.store');
        Route::post('/visits/{visit}/report', [\App\Http\Controllers\ChronicMonitoringController::class, 'updateVisitReport'])->middleware('role_or_permission:admin|super admin|chronic_socialization_report|chronic_socialization_manage|menu_chronic_monitoring')->name('visits.report');
        Route::post('/visits/{visit}/notify-wa', [\App\Http\Controllers\ChronicMonitoringController::class, 'notifyOfficerWa'])->middleware('role_or_permission:admin|super admin|chronic_monitoring_whatsapp|chronic_socialization_manage|menu_chronic_monitoring')->name('visits.notify-wa');
        Route::delete('/visits/{visit}', [\App\Http\Controllers\ChronicMonitoringController::class, 'destroyVisit'])->middleware('role_or_permission:admin|super admin|chronic_socialization_delete|chronic_socialization_manage')->name('visits.destroy');
    });

    // ── Customer Billing (Terima Setoran Lapangan) ─────────────────────
    Route::middleware(['company_module:billing', 'permission:menu_customer_billing|menu_invoices'])->group(function () {
        Route::get('/customer-billing', [\App\Http\Controllers\CustomerBillingController::class, 'index'])->name('customer-billing.index');
        Route::get('/customer-billing/export', [\App\Http\Controllers\CustomerBillingController::class, 'exportReport'])->name('customer-billing.export');
        Route::get('/customer-billing/{invoice}/print', [\App\Http\Controllers\CustomerBillingController::class, 'printInvoice'])->name('customer-billing.print');
        Route::get('/customer-billing/{invoice}/print-promise', [\App\Http\Controllers\InvoiceController::class, 'printPromise'])->name('customer-billing.print-promise');
        Route::post('/customer-billing/{invoice}/collect', [\App\Http\Controllers\CustomerBillingController::class, 'collect'])->name('customer-billing.collect');
        Route::post('/customer-billing/{invoice}/promise', [\App\Http\Controllers\InvoiceController::class, 'promise'])->name('customer-billing.promise');
        Route::post('/customer-billing/{invoice}/promise-signature', [\App\Http\Controllers\InvoiceController::class, 'savePromiseSignature'])->name('customer-billing.promise-signature');
        Route::post('/customer-billing/{invoice}/rollback', [\App\Http\Controllers\InvoiceController::class, 'rollback'])->name('customer-billing.rollback');
    });

    // ── Validasi Setoran Lapangan (Kasir / Admin) ─────────────────
    Route::middleware(['company_module:billing', 'permission:menu_customer_settlements|customer_settlements_approve|menu_customer_billing'])->group(function () {
        Route::get('/customer-settlements', [\App\Http\Controllers\CustomerBillingController::class, 'settlements'])->name('customer-settlements.index');
        Route::get('/customer-settlements/export', [\App\Http\Controllers\CustomerBillingController::class, 'exportSettlements'])->name('customer-settlements.export');
        Route::post('/customer-settlements/{payment}/approve', [\App\Http\Controllers\CustomerBillingController::class, 'approve'])->name('customer-settlements.approve');
        Route::post('/customer-settlements/{payment}/cancel', [\App\Http\Controllers\CustomerBillingController::class, 'cancel'])->name('customer-settlements.cancel');
    });

    // ── Laporan Keuangan Global & Pajak ───────────────────────────
    Route::middleware(['company_module:billing', 'permission:menu_financial_reports'])->group(function () {
        Route::get('tax-reports/print', [\App\Http\Controllers\TaxReportController::class, 'print'])->name('tax.reports.print');
        Route::get('tax-reports', [\App\Http\Controllers\TaxReportController::class, 'index'])->name('tax.reports.index');
        Route::get('/financial-reports/print', [\App\Http\Controllers\FinancialReportController::class, 'print'])->name('financial-reports.print');
        Route::get('/financial-reports/print-transaction/{id}', [\App\Http\Controllers\FinancialReportController::class, 'printTransaction'])->name('financial-reports.print-transaction');
        Route::get('/financial-reports', [\App\Http\Controllers\FinancialReportController::class, 'index'])->name('financial-reports.index');
        Route::get('/customer-reports', [\App\Http\Controllers\CustomerReportController::class, 'index'])->name('customer-reports.index');
    });

    // ── Kemitraan & Bagi Hasil (Profit Sharing) ────────────────────
    Route::middleware(['company_module:billing', 'role_or_permission:admin|super admin|noc|finance|hrd & finance|hrd & keuangan|hrd|menu_profit_sharing|profit_sharing_manage'])->prefix('profit-sharing')->name('profit-sharing.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ProfitSharingController::class, 'index'])->name('index');
        Route::post('/schemes', [\App\Http\Controllers\ProfitSharingController::class, 'storeScheme'])->name('schemes.store');
        Route::delete('/schemes/{scheme}', [\App\Http\Controllers\ProfitSharingController::class, 'deleteScheme'])->name('schemes.destroy');
        Route::post('/partnerships', [\App\Http\Controllers\ProfitSharingController::class, 'storePartnership'])->name('partnerships.store');
        Route::delete('/partnerships/{partnership}', [\App\Http\Controllers\ProfitSharingController::class, 'deletePartnership'])->name('partnerships.destroy');
        Route::post('/settlement', [\App\Http\Controllers\ProfitSharingController::class, 'saveSettlement'])->name('settlement.store');
        Route::post('/settlement/{settlement}/status', [\App\Http\Controllers\ProfitSharingController::class, 'updateSettlementStatus'])->name('settlement.status');
        Route::get('/settlement/{settlement}/print', [\App\Http\Controllers\ProfitSharingController::class, 'printSettlement'])->name('settlement.print');
        Route::post('/simulate', [\App\Http\Controllers\ProfitSharingController::class, 'quickSimulate'])->name('simulate');
    });

    // ── Ticketing & Gangguan ───────────────────────────────────
    Route::middleware(['company_module:tickets'])->group(function () {
        Route::resource('tickets', TicketController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    // ── Penanganan Sigap (PGS) ──────────────────────────────────
    Route::middleware(['company_module:tickets', 'permission:menu_pgs|menu_pgs_jadwal|menu_pgs_laporan'])->group(function () {
        Route::get('pgs', [\App\Http\Controllers\PgsController::class, 'index'])->name('pgs.index');
        Route::get('pgs/jadwal', [\App\Http\Controllers\PgsController::class, 'jadwal'])->name('pgs.jadwal');
        Route::get('pgs/laporan', [\App\Http\Controllers\PgsController::class, 'laporan'])->name('pgs.laporan');
        Route::get('pgs/{pgs}/print', [\App\Http\Controllers\PgsController::class, 'print'])->name('pgs.print');
        Route::post('pgs', [\App\Http\Controllers\PgsController::class, 'store'])->name('pgs.store');
        Route::post('pgs/{pgs}/resolve-admin', [\App\Http\Controllers\PgsController::class, 'resolveByAdmin'])->name('pgs.resolve-admin');
        Route::post('pgs/{pgs}/escalate', [\App\Http\Controllers\PgsController::class, 'escalateToLead'])->name('pgs.escalate');
        Route::post('pgs/{pgs}/schedule', [\App\Http\Controllers\PgsController::class, 'schedule'])->name('pgs.schedule');
        Route::post('pgs/{pgs}/report', [\App\Http\Controllers\PgsController::class, 'submitReport'])->name('pgs.report');
        Route::post('pgs/{pgs}/request-material', [\App\Http\Controllers\PgsController::class, 'requestMaterial'])->name('pgs.request-material');
        Route::post('pgs/{pgs}/material-requests/{materialRequest}/approve', [\App\Http\Controllers\PgsController::class, 'approveMaterialRequest'])->name('pgs.material-requests.approve');
        Route::post('pgs/{pgs}/material-requests/{materialRequest}/reject', [\App\Http\Controllers\PgsController::class, 'rejectMaterialRequest'])->name('pgs.material-requests.reject');
        Route::post('pgs/{pgs}/request-ont', [\App\Http\Controllers\PgsController::class, 'requestOnt'])->name('pgs.request-ont');
        Route::post('pgs/{pgs}/prepare-ont', [\App\Http\Controllers\PgsController::class, 'prepareOnt'])->name('pgs.prepare-ont');
        Route::post('pgs/{pgs}/cancel-ont', [\App\Http\Controllers\PgsController::class, 'cancelOnt'])->name('pgs.cancel-ont');
        Route::post('pgs/{pgs}/reject-ont', [\App\Http\Controllers\PgsController::class, 'rejectOnt'])->name('pgs.reject-ont');
        Route::post('pgs/{pgs}/installed-materials', [\App\Http\Controllers\PgsController::class, 'storeInstalledMaterial'])->name('pgs.installed-materials.store');
        Route::post('pgs/{pgs}/dismantles/{dismantle}/handover', [\App\Http\Controllers\PgsController::class, 'confirmDismantleHandover'])->name('pgs.dismantles.handover');
        Route::delete('pgs/{pgs}', [\App\Http\Controllers\PgsController::class, 'destroy'])->name('pgs.destroy');
        Route::post('pgs/bulk-destroy', [\App\Http\Controllers\PgsController::class, 'bulkDestroy'])->name('pgs.bulk-destroy');
    });

    // ── Penanganan Gangguan Komplain (PGK) ───────────────────────
    Route::middleware(['company_module:tickets', 'permission:menu_pgk|menu_pgk_jadwal|menu_pgk_laporan'])->group(function () {
        Route::get('pgk', [\App\Http\Controllers\PgkController::class, 'index'])->name('pgk.index');
        Route::get('pgk/jadwal', [\App\Http\Controllers\PgkController::class, 'jadwal'])->name('pgk.jadwal');
        Route::get('pgk/laporan', [\App\Http\Controllers\PgkController::class, 'laporan'])->name('pgk.laporan');
        Route::get('pgk/{pgk}/print', [\App\Http\Controllers\PgkController::class, 'print'])->name('pgk.print');
        Route::post('pgk', [\App\Http\Controllers\PgkController::class, 'store'])->name('pgk.store');
        Route::post('pgk/{pgk}/resolve-admin', [\App\Http\Controllers\PgkController::class, 'resolveByAdmin'])->name('pgk.resolve-admin');
        Route::post('pgk/{pgk}/escalate', [\App\Http\Controllers\PgkController::class, 'escalateToLead'])->name('pgk.escalate');
        Route::post('pgk/{pgk}/schedule', [\App\Http\Controllers\PgkController::class, 'schedule'])->name('pgk.schedule');
        Route::post('pgk/{pgk}/report', [\App\Http\Controllers\PgkController::class, 'submitReport'])->name('pgk.report');
        Route::post('pgk/{pgk}/request-material', [\App\Http\Controllers\PgkController::class, 'requestMaterial'])->name('pgk.request-material');
        Route::post('pgk/{pgk}/material-requests/{materialRequest}/approve', [\App\Http\Controllers\PgkController::class, 'approveMaterialRequest'])->name('pgk.material-requests.approve');
        Route::post('pgk/{pgk}/material-requests/{materialRequest}/reject', [\App\Http\Controllers\PgkController::class, 'rejectMaterialRequest'])->name('pgk.material-requests.reject');
        Route::post('pgk/{pgk}/request-ont', [\App\Http\Controllers\PgkController::class, 'requestOnt'])->name('pgk.request-ont');
        Route::post('pgk/{pgk}/prepare-ont', [\App\Http\Controllers\PgkController::class, 'prepareOnt'])->name('pgk.prepare-ont');
        Route::post('pgk/{pgk}/cancel-ont', [\App\Http\Controllers\PgkController::class, 'cancelOnt'])->name('pgk.cancel-ont');
        Route::post('pgk/{pgk}/reject-ont', [\App\Http\Controllers\PgkController::class, 'rejectOnt'])->name('pgk.reject-ont');
        Route::post('pgk/{pgk}/installed-materials', [\App\Http\Controllers\PgkController::class, 'storeInstalledMaterial'])->name('pgk.installed-materials.store');
        Route::post('pgk/{pgk}/dismantles/{dismantle}/handover', [\App\Http\Controllers\PgkController::class, 'confirmDismantleHandover'])->name('pgk.dismantles.handover');
        Route::delete('pgk/{pgk}', [\App\Http\Controllers\PgkController::class, 'destroy'])->name('pgk.destroy');
        Route::post('pgk/bulk-destroy', [\App\Http\Controllers\PgkController::class, 'bulkDestroy'])->name('pgk.bulk-destroy');
    });

    // ── Penanganan Gangguan Jalur (PGJ) ──────────────────────────
    Route::middleware(['company_module:tickets', 'permission:menu_pgj|menu_pgj_jadwal|menu_pgj_laporan'])->group(function () {
        Route::get('pgj', [\App\Http\Controllers\PgjController::class, 'index'])->name('pgj.index');
        Route::get('pgj/jadwal', [\App\Http\Controllers\PgjController::class, 'jadwal'])->name('pgj.jadwal');
        Route::get('pgj/laporan', [\App\Http\Controllers\PgjController::class, 'laporan'])->name('pgj.laporan');
        Route::get('pgj/{pgj}/print', [\App\Http\Controllers\PgjController::class, 'print'])->name('pgj.print');
        Route::post('pgj', [\App\Http\Controllers\PgjController::class, 'store'])->name('pgj.store');
        Route::post('pgj/{pgj}/resolve-admin', [\App\Http\Controllers\PgjController::class, 'resolveByAdmin'])->name('pgj.resolve-admin');
        Route::post('pgj/{pgj}/escalate', [\App\Http\Controllers\PgjController::class, 'escalateToLead'])->name('pgj.escalate');
        Route::post('pgj/{pgj}/schedule', [\App\Http\Controllers\PgjController::class, 'schedule'])->name('pgj.schedule');
        Route::post('pgj/{pgj}/report', [\App\Http\Controllers\PgjController::class, 'submitReport'])->name('pgj.report');
        Route::post('pgj/{pgj}/request-material', [\App\Http\Controllers\PgjController::class, 'requestMaterial'])->name('pgj.request-material');
        Route::post('pgj/{pgj}/material-requests/{materialRequest}/approve', [\App\Http\Controllers\PgjController::class, 'approveMaterialRequest'])->name('pgj.material-requests.approve');
        Route::post('pgj/{pgj}/material-requests/{materialRequest}/reject', [\App\Http\Controllers\PgjController::class, 'rejectMaterialRequest'])->name('pgj.material-requests.reject');
        Route::post('pgj/bulk-delete', [\App\Http\Controllers\PgjController::class, 'bulkDestroy'])->name('pgj.bulk-delete');
        Route::delete('pgj/{pgj}', [\App\Http\Controllers\PgjController::class, 'destroy'])->name('pgj.destroy');
    });
    
    // CBP / Cabut Perangkat
    Route::middleware(['company_module:tickets', 'permission:menu_cbp|menu_cbp_jadwal|menu_cbp_laporan|cbp_manage|cbp_btn_request|cbp_btn_dispatch|cbp_btn_assign|cbp_btn_report'])->group(function () {
        Route::get('cbp', [\App\Http\Controllers\CbpRequestController::class, 'index'])->name('cbp.index');
        Route::get('cbp/jadwal', [\App\Http\Controllers\CbpRequestController::class, 'jadwal'])->name('cbp.jadwal');
        Route::get('cbp/laporan', [\App\Http\Controllers\CbpRequestController::class, 'laporan'])->name('cbp.laporan');
        Route::post('cbp', [\App\Http\Controllers\CbpRequestController::class, 'store'])->name('cbp.store');
        Route::post('cbp/{cbp}/assign', [\App\Http\Controllers\CbpRequestController::class, 'assign'])->name('cbp.assign');
        Route::post('cbp/{cbp}/reschedule', [\App\Http\Controllers\CbpRequestController::class, 'reschedule'])->name('cbp.reschedule');
        Route::post('cbp/{cbp}/status', [\App\Http\Controllers\CbpRequestController::class, 'updateStatus'])->name('cbp.status');
        Route::post('cbp/{cbp}/dispatch-schedule', [\App\Http\Controllers\CbpRequestController::class, 'dispatchToSchedule'])->name('cbp.dispatch-schedule');
        Route::post('cbp/{cbp}/retract-schedule', [\App\Http\Controllers\CbpRequestController::class, 'retractFromSchedule'])->name('cbp.retract-schedule');
        Route::post('cbp/{cbp}/cancel', [\App\Http\Controllers\CbpRequestController::class, 'cancel'])->name('cbp.cancel');
        Route::delete('cbp/{cbp}', [\App\Http\Controllers\CbpRequestController::class, 'destroy'])->name('cbp.destroy');
        Route::post('cbp/bulk-delete', [\App\Http\Controllers\CbpRequestController::class, 'bulkDestroy'])->name('cbp.bulk-destroy');
    });
    // Route::resource('schedules', TechnicianScheduleController::class);

    // ── Penggajian & Insentif (Payroll) ────────────────────────
    Route::middleware(['company_module:payroll', 'permission:menu_payroll|payroll_view_own|payroll_tab_slip|payroll_tab_incentives|payroll_tab_target|menu_target_market|menu_incentives_deductions|menu_settings_payroll|menu_payroll_categories|menu_master_fees'])->group(function () {
        Route::get('/payroll', [\App\Http\Controllers\PayrollController::class, 'index'])->name('payroll.index');
        Route::post('/payroll/settings', [\App\Http\Controllers\PayrollController::class, 'updateSettings'])->middleware(['permission:menu_payroll|menu_settings_payroll'])->name('payroll.settings.update');
        Route::post('/payroll/{user}/incentives', [\App\Http\Controllers\PayrollController::class, 'storeIncentive'])->name('payroll.incentive.store');
        Route::delete('/payroll/incentives/{incentive}', [\App\Http\Controllers\PayrollController::class, 'destroyIncentive'])->name('payroll.incentive.destroy');
        Route::post('/payroll/{user}/deductions', [\App\Http\Controllers\PayrollController::class, 'storeDeduction'])->name('payroll.deduction.store');
        Route::delete('/payroll/deductions/{deduction}', [\App\Http\Controllers\PayrollController::class, 'destroyDeduction'])->name('payroll.deduction.destroy');
        Route::post('/payroll/{user}/disburse', [\App\Http\Controllers\PayrollController::class, 'disburse'])->name('payroll.disburse');
        Route::post('/payroll/disburse-all', [\App\Http\Controllers\PayrollController::class, 'disburseAll'])->name('payroll.disburse-all');
        Route::post('/payroll/{user}/update-bpjs-bank', [\App\Http\Controllers\PayrollController::class, 'updateBpjsBank'])->name('payroll.update-bpjs-bank');
        Route::post('/payroll/clean-orphaned-incentives', [\App\Http\Controllers\PayrollController::class, 'cleanOrphanedIncentives'])->name('payroll.clean-orphaned');

        // Insentif & Potongan List
        Route::get('/insentif-potongan', [\App\Http\Controllers\IncentiveDeductionController::class, 'index'])->name('insentif-potongan.index');
        Route::delete('/insentif-potongan/destroy', [\App\Http\Controllers\IncentiveDeductionController::class, 'destroyRecord'])->name('insentif-potongan.destroy');
        Route::post('/insentif-potongan/disburse', [\App\Http\Controllers\IncentiveDeductionController::class, 'disburseIncentive'])->name('insentif-potongan.disburse');
        
        // Master Insentif & Potongan (khusus pemegang izin master payroll categories / menu_payroll)
        Route::get('api/payroll-categories/active', [\App\Http\Controllers\PayrollCategoryController::class, 'getActiveCategories'])
            ->middleware(['permission:menu_payroll|menu_payroll_categories|menu_incentives_deductions'])
            ->name('payroll-categories.active');
        Route::middleware(['permission:menu_payroll_categories|menu_settings_payroll'])->group(function () {
            Route::resource('settings/payroll-categories', \App\Http\Controllers\PayrollCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::post('settings/payroll-categories/{payroll_category}/update', [\App\Http\Controllers\PayrollCategoryController::class, 'update'])->name('payroll-categories.update.post');
            Route::post('settings/payroll-categories/{payroll_category}/delete', [\App\Http\Controllers\PayrollCategoryController::class, 'destroy'])->name('payroll-categories.destroy.post');
            Route::post('settings/payroll-categories/{payroll_category}/toggle', [\App\Http\Controllers\PayrollCategoryController::class, 'toggleActive'])->name('payroll-categories.toggle');
        });

        // Master Fee (khusus pemegang izin master fees)
        Route::middleware(['permission:menu_master_fees|menu_settings_payroll'])->group(function () {
            Route::resource('settings/master-fees', \App\Http\Controllers\MasterFeeController::class)->only(['index', 'store', 'update', 'destroy']);
            Route::post('settings/master-fees/{master_fee}/update', [\App\Http\Controllers\MasterFeeController::class, 'update'])->name('master-fees.update.post');
            Route::post('settings/master-fees/{master_fee}/delete', [\App\Http\Controllers\MasterFeeController::class, 'destroy'])->name('master-fees.destroy.post');
            Route::post('settings/master-fees/{master_fee}/toggle', [\App\Http\Controllers\MasterFeeController::class, 'toggleActive'])->name('master-fees.toggle');
        });

        // Pengaturan Disbursement Payroll (Flip/Xendit/Duitku keys — DIBATASI ketat ke menu_settings_payroll!)
        Route::middleware(['permission:menu_settings_payroll'])->group(function () {
            Route::get('/settings/payroll', [\App\Http\Controllers\SettingController::class, 'payroll'])->name('settings.payroll');
            Route::post('/settings/payroll', [\App\Http\Controllers\SettingController::class, 'updatePayroll'])->name('settings.payroll.update');
            Route::post('/settings/payroll/test-xendit', [\App\Http\Controllers\SettingController::class, 'testXendit'])->name('settings.payroll.test-xendit');
            Route::post('/settings/payroll/test-flip', [\App\Http\Controllers\SettingController::class, 'testFlip'])->name('settings.payroll.test-flip');
            Route::post('/settings/payroll/test-duitku', [\App\Http\Controllers\SettingController::class, 'testDuitku'])->name('settings.payroll.test-duitku');
        });
    });

    // ── Bonus Target Market (Modul Fleksibel Mandiri) ───────────
    Route::middleware(['company_module:target_market', 'permission:menu_target_market|payroll_tab_target|target_market_manage|target_market_program_create|target_market_program_toggle|target_market_program_delete|target_market_recalculate|target_market_sync_payroll'])->group(function () {
        Route::get('/bonus-target-market', [\App\Http\Controllers\TargetMarketController::class, 'index'])->name('bonus-target-market.index');
        Route::post('/bonus-target-market/programs', [\App\Http\Controllers\TargetMarketController::class, 'storeProgram'])->name('bonus-target-market.programs.store');
        Route::post('/bonus-target-market/programs/{program}/update', [\App\Http\Controllers\TargetMarketController::class, 'updateProgram'])->name('bonus-target-market.programs.update');
        Route::post('/bonus-target-market/programs/{program}/toggle', [\App\Http\Controllers\TargetMarketController::class, 'toggleProgram'])->name('bonus-target-market.programs.toggle');
        Route::delete('/bonus-target-market/programs/{program}', [\App\Http\Controllers\TargetMarketController::class, 'destroyProgram'])->name('bonus-target-market.programs.destroy');
        Route::post('/bonus-target-market/programs/{program}/destroy', [\App\Http\Controllers\TargetMarketController::class, 'destroyProgram'])->name('bonus-target-market.programs.destroy.post');
        Route::post('/bonus-target-market/programs/{program}/delete', [\App\Http\Controllers\TargetMarketController::class, 'destroyProgram'])->name('bonus-target-market.programs.delete.post');
        Route::post('/bonus-target-market/recalculate', [\App\Http\Controllers\TargetMarketController::class, 'recalculate'])->name('bonus-target-market.recalculate');
        Route::post('/bonus-target-market/sync-payroll', [\App\Http\Controllers\TargetMarketController::class, 'syncToPayroll'])->name('bonus-target-market.sync-payroll');
    });

    // ── WhatsApp Gateway & Blast Cerdas ───────────────────────
    Route::middleware(['permission:menu_whatsapp_blast'])->prefix('whatsapp-blast')->name('whatsapp-blast.')->group(function () {
        Route::get('/', [\App\Http\Controllers\WhatsAppBlastController::class, 'index'])->name('index');
        Route::get('/status', [\App\Http\Controllers\WhatsAppBlastController::class, 'getStatus'])->name('status');
        Route::post('/logout', [\App\Http\Controllers\WhatsAppBlastController::class, 'logout'])->name('logout');
        Route::post('/restart', [\App\Http\Controllers\WhatsAppBlastController::class, 'restart'])->name('restart');
        Route::post('/recipients', [\App\Http\Controllers\WhatsAppBlastController::class, 'getRecipients'])->name('recipients');
        Route::post('/campaigns', [\App\Http\Controllers\WhatsAppBlastController::class, 'createCampaign'])->name('campaigns.create');
        Route::post('/campaigns/{campaign}/dispatch', [\App\Http\Controllers\WhatsAppBlastController::class, 'dispatchRecipient'])->name('campaigns.dispatch');
        Route::post('/campaigns/{campaign}/complete', [\App\Http\Controllers\WhatsAppBlastController::class, 'completeCampaign'])->name('campaigns.complete');
        Route::post('/test-send', [\App\Http\Controllers\WhatsAppBlastController::class, 'testSend'])->name('test-send');
        Route::post('/settings', [\App\Http\Controllers\WhatsAppBlastController::class, 'updateSettings'])->name('settings.update');
        Route::get('/auto-invoice/status', [\App\Http\Controllers\WhatsAppBlastController::class, 'getAutoInvoiceStatus'])->name('auto-invoice.status');
        Route::post('/auto-invoice/settings', [\App\Http\Controllers\WhatsAppBlastController::class, 'saveAutoInvoiceSettings'])->name('auto-invoice.settings');
        Route::post('/auto-invoice/run-now', [\App\Http\Controllers\WhatsAppBlastController::class, 'runAutoInvoiceNow'])->name('auto-invoice.run-now');
        Route::post('/auto-invoice/reset-failed', [\App\Http\Controllers\WhatsAppBlastController::class, 'resetAutoInvoiceFailed'])->name('auto-invoice.reset-failed');
        Route::post('/auto-invoice/test-send', [\App\Http\Controllers\WhatsAppBlastController::class, 'testSendAutoInvoice'])->name('auto-invoice.test-send');
        Route::post('/auto-paid/settings', [\App\Http\Controllers\WhatsAppBlastController::class, 'saveAutoPaidSettings'])->name('auto-paid.settings');
        Route::post('/auto-paid/test-send', [\App\Http\Controllers\WhatsAppBlastController::class, 'testSendAutoPaid'])->name('auto-paid.test-send');
        Route::post('/auto-paid/reset-failed', [\App\Http\Controllers\WhatsAppBlastController::class, 'resetAutoPaidFailed'])->name('auto-paid.reset-failed');
    });

    // ── Master Area ──────────────────────────────
    Route::middleware(['permission:menu_settings_areas'])->group(function () {
        Route::resource('settings/areas', \App\Http\Controllers\AreaController::class)->except(['create', 'show', 'edit']);
        Route::post('settings/areas/{area}/update', [\App\Http\Controllers\AreaController::class, 'update'])->name('areas.update.post');
        Route::post('settings/areas/{area}/delete', [\App\Http\Controllers\AreaController::class, 'destroy'])->name('areas.destroy.post');
    });

    // ── Master Kategori Pengeluaran & Pemasukan ──────────────────
    Route::middleware(['permission:menu_settings_areas|menu_income_categories|menu_expense_categories|menu_financial_reports|menu_reseller_reports'])->group(function () {
        Route::resource('settings/expense-categories', \App\Http\Controllers\ExpenseCategoryController::class)->except(['create', 'show', 'edit']);
        Route::post('settings/expense-categories/{expenseCategory}/update', [\App\Http\Controllers\ExpenseCategoryController::class, 'update'])->name('expense-categories.update.post');
        Route::post('settings/expense-categories/{expenseCategory}/delete', [\App\Http\Controllers\ExpenseCategoryController::class, 'destroy'])->name('expense-categories.destroy.post');
        Route::post('settings/expense-categories/{expenseCategory}/toggle', [\App\Http\Controllers\ExpenseCategoryController::class, 'toggleStatus'])->name('expense-categories.toggle');
        Route::get('api/expense-categories/active', [\App\Http\Controllers\ExpenseCategoryController::class, 'getActiveCategories'])->name('expense-categories.active');

        Route::resource('settings/income-categories', \App\Http\Controllers\IncomeCategoryController::class)->except(['create', 'show', 'edit']);
        Route::post('settings/income-categories/{incomeCategory}/update', [\App\Http\Controllers\IncomeCategoryController::class, 'update'])->name('income-categories.update.post');
        Route::post('settings/income-categories/{incomeCategory}/delete', [\App\Http\Controllers\IncomeCategoryController::class, 'destroy'])->name('income-categories.destroy.post');
        Route::post('settings/income-categories/{incomeCategory}/toggle', [\App\Http\Controllers\IncomeCategoryController::class, 'toggleStatus'])->name('income-categories.toggle');
        Route::get('api/income-categories/active', [\App\Http\Controllers\IncomeCategoryController::class, 'getActiveCategories'])->name('income-categories.active');
    });
    
    // ── Pengaturan Branding, Billing, Absensi & API ────────────
    Route::middleware(['permission:menu_settings_branding'])->group(function () {
        Route::get('/settings/branding', [\App\Http\Controllers\SettingController::class, 'branding'])->name('settings.branding');
        Route::post('/settings/branding', [\App\Http\Controllers\SettingController::class, 'updateBranding'])->name('settings.branding.update');

        // Template Syarat & Ketentuan Berlangganan
        Route::get('/settings/terms-conditions', [\App\Http\Controllers\SubscriptionTermsController::class, 'index'])->name('settings.terms-conditions');
        Route::post('/settings/terms-conditions', [\App\Http\Controllers\SubscriptionTermsController::class, 'update'])->name('settings.terms-conditions.update');
        Route::post('/settings/terms-conditions/reset', [\App\Http\Controllers\SubscriptionTermsController::class, 'resetToDefault'])->name('settings.terms-conditions.reset');
    });

    Route::middleware(['permission:menu_settings_billing'])->group(function () {
        Route::get('/settings/billing', [\App\Http\Controllers\SettingController::class, 'billing'])->name('settings.billing');
        Route::post('/settings/billing', [\App\Http\Controllers\SettingController::class, 'updateBilling'])->name('settings.billing.update');
        Route::get('/settings/invoice-template/preview', [\App\Http\Controllers\SettingController::class, 'previewInvoiceTemplate'])->name('settings.invoice-template.preview');
    });

    Route::middleware(['permission:menu_settings_billing|menu_settings_branding|menu_vouchers_profiles|menu_vouchers|menu_routers'])->group(function () {
        Route::get('/settings/hotspot-login', [\App\Http\Controllers\HotspotLoginTemplateController::class, 'index'])->name('settings.hotspot-login');
        Route::post('/settings/hotspot-login/settings', [\App\Http\Controllers\HotspotLoginTemplateController::class, 'updateSettings'])->name('settings.hotspot-login.settings');
        Route::post('/settings/hotspot-login/banners', [\App\Http\Controllers\HotspotLoginTemplateController::class, 'uploadBanner'])->name('settings.hotspot-login.banners.upload');
        Route::post('/settings/hotspot-login/banners/reorder', [\App\Http\Controllers\HotspotLoginTemplateController::class, 'reorderBanners'])->name('settings.hotspot-login.banners.reorder');
        Route::post('/settings/hotspot-login/banners/{bannerId}/replace', [\App\Http\Controllers\HotspotLoginTemplateController::class, 'replaceBanner'])->name('settings.hotspot-login.banners.replace');
        Route::post('/settings/hotspot-login/banners/{bannerId}/toggle', [\App\Http\Controllers\HotspotLoginTemplateController::class, 'toggleBanner'])->name('settings.hotspot-login.banners.toggle');
        Route::post('/settings/hotspot-login/banners/{bannerId}/delete', [\App\Http\Controllers\HotspotLoginTemplateController::class, 'deleteBanner'])->name('settings.hotspot-login.banners.delete');
        Route::delete('/settings/hotspot-login/banners/{bannerId}', [\App\Http\Controllers\HotspotLoginTemplateController::class, 'deleteBanner'])->name('settings.hotspot-login.banners.destroy');

        Route::get('/settings/hotspot-template/preview', [\App\Http\Controllers\SettingController::class, 'previewHotspotTemplate'])->name('settings.hotspot-template.preview');
        Route::get('/settings/hotspot-template/download', [\App\Http\Controllers\SettingController::class, 'downloadHotspotTemplate'])->name('settings.hotspot-template.download');
    });

    Route::middleware(['permission:menu_settings_attendance'])->group(function () {
        Route::get('/settings/attendance', [\App\Http\Controllers\SettingController::class, 'attendance'])->name('settings.attendance');
        Route::post('/settings/attendance', [\App\Http\Controllers\SettingController::class, 'updateAttendance'])->name('settings.attendance.update');
    });

    Route::middleware(['permission:menu_settings_api'])->group(function () {
        Route::get('/settings/api', function () {
            return inertia('Settings/Api');
        })->name('settings.api');
        Route::post('/settings/api/test', [\App\Http\Controllers\SettingController::class, 'apiTest'])->name('settings.api.test');
        Route::post('/settings/api/sync', [\App\Http\Controllers\SettingController::class, 'apiSync'])->name('settings.api.sync');
        Route::post('/settings/api/token', function (Illuminate\Http\Request $request) {
            $user = $request->user();
            if (!$user || !$user->isSuperAdmin()) {
                abort(403, 'Hanya Super Admin Holding yang dapat membuat token integrasi API.');
            }
            $user->tokens()->where('name', 'Integrasi-app-LK')->delete();
            $token = $user->createToken('Integrasi-app-LK')->plainTextToken;
            return response()->json(['token' => $token]);
        })->name('settings.api.token');
    });

    Route::middleware(['role_or_permission:admin|super admin|superadmin|menu_settings_roles|menu_data_masking'])->group(function () {
        // Privasi Data & Masking Omset (juga dicek isHoldingSuperAdmin di controller)
        Route::get('/settings/data-masking', [\App\Http\Controllers\DataMaskingController::class, 'index'])->name('settings.data-masking.index');
        Route::post('/settings/data-masking', [\App\Http\Controllers\DataMaskingController::class, 'update'])->name('settings.data-masking.update');
        Route::post('/settings/data-masking/simulate', [\App\Http\Controllers\DataMaskingController::class, 'simulate'])->name('settings.data-masking.simulate');
        Route::post('/settings/data-masking/toggle-preview', [\App\Http\Controllers\DataMaskingController::class, 'togglePreview'])->name('settings.data-masking.toggle-preview');
    });

    Route::middleware(['company_module:resellers', 'role_or_permission:admin|super admin|superadmin|menu_settings_roles|menu_settings_resellers'])->group(function () {
        Route::get('/settings/resellers', [\App\Http\Controllers\ResellerSettingController::class, 'index'])->name('settings.resellers.index');
        Route::post('/settings/resellers/save-registration-settings', [\App\Http\Controllers\ResellerSettingController::class, 'saveRegistrationSettings'])->name('settings.resellers.save-registration-settings');
        Route::post('/settings/resellers/{reseller}/approve', [\App\Http\Controllers\ResellerSettingController::class, 'approveReseller'])->name('settings.resellers.approve');
        Route::post('/settings/resellers/{reseller}/reject', [\App\Http\Controllers\ResellerSettingController::class, 'rejectReseller'])->name('settings.resellers.reject');
        Route::post('/settings/resellers/{user}/update', [\App\Http\Controllers\ResellerSettingController::class, 'update'])->name('settings.resellers.update.post');
        Route::post('/settings/resellers/users/store', [\App\Http\Controllers\ResellerSettingController::class, 'storeUser'])->name('settings.resellers.user.store');
        Route::post('/settings/resellers/users/{user}/update', [\App\Http\Controllers\ResellerSettingController::class, 'updateUser'])->name('settings.resellers.user.update');
        Route::delete('/settings/resellers/users/{user}', [\App\Http\Controllers\ResellerSettingController::class, 'destroyUser'])->name('settings.resellers.user.destroy');
        Route::post('/settings/resellers/record/{reseller}/access', [\App\Http\Controllers\ResellerSettingController::class, 'updateResellerAccess'])->name('settings.resellers.record.access');
        Route::post('/settings/resellers/record/{reseller}/update', [\App\Http\Controllers\ResellerSettingController::class, 'updateResellerRecord'])->name('settings.resellers.record.update');
        Route::delete('/settings/resellers/record/{reseller}', [\App\Http\Controllers\ResellerSettingController::class, 'destroyResellerRecord'])->name('settings.resellers.record.destroy');
    });

    // Data Migration Center (Holding Super Admin + Mitra Admin/Operator dengan modul data_migration aktif)
    Route::middleware(['company_module:data_migration', 'role_or_permission:owner mitra|admin|super admin|superadmin|menu_data_migration|menu_settings_roles'])->group(function () {
        Route::get('/settings/data-migration', [\App\Http\Controllers\DataMigrationController::class, 'index'])->name('settings.data-migration.index');
        Route::get('/settings/data-migration/template/{category}', [\App\Http\Controllers\DataMigrationController::class, 'downloadTemplate'])->name('settings.data-migration.template');
        Route::post('/settings/data-migration/dry-run', [\App\Http\Controllers\DataMigrationController::class, 'dryRun'])->name('settings.data-migration.dry-run');
        Route::post('/settings/data-migration/execute', [\App\Http\Controllers\DataMigrationController::class, 'execute'])->name('settings.data-migration.execute');
        Route::post('/settings/data-migration/error-report', [\App\Http\Controllers\DataMigrationController::class, 'downloadErrorReport'])->name('settings.data-migration.error-report');
        Route::post('/settings/data-migration/mikrotik/scan', [\App\Http\Controllers\DataMigrationController::class, 'scanMikrotik'])->name('settings.data-migration.mikrotik.scan');
        Route::post('/settings/data-migration/mikrotik/import', [\App\Http\Controllers\DataMigrationController::class, 'importMikrotik'])->name('settings.data-migration.mikrotik.import');
        Route::post('/settings/data-migration/freeradius/parse', [\App\Http\Controllers\DataMigrationController::class, 'parseFreeRadius'])->name('settings.data-migration.freeradius.parse');
        Route::post('/settings/data-migration/freeradius/import', [\App\Http\Controllers\DataMigrationController::class, 'importFreeRadius'])->name('settings.data-migration.freeradius.import');
        Route::post('/settings/data-migration/sync-radius', [\App\Http\Controllers\DataMigrationController::class, 'syncRadius'])->name('settings.data-migration.sync-radius');
    });

    // ── Manajemen Role & Hak Akses ─────────────────────────────
    Route::middleware(['role_or_permission:owner mitra|admin|super admin|superadmin|menu_settings_roles|menu_data_masking|menu_settings_resellers'])->group(function () {
        Route::resource('settings/roles', \App\Http\Controllers\RoleController::class)->except(['create', 'show', 'edit']);
        Route::post('settings/roles/{role}/update', [\App\Http\Controllers\RoleController::class, 'update'])->name('roles.update.post');
        Route::post('settings/roles/{role}/clone', [\App\Http\Controllers\RoleController::class, 'clone'])->name('roles.clone');
        Route::post('settings/roles/{role}/apply-preset', [\App\Http\Controllers\RoleController::class, 'applyPreset'])->name('roles.apply-preset');
        Route::post('settings/roles/{role}/delete', [\App\Http\Controllers\RoleController::class, 'destroy'])->name('roles.destroy.post');
    });

    // ── Manajemen Mitra / Multi-Company (Holding) ─────────────
    Route::resource('settings/companies', \App\Http\Controllers\CompanyController::class)->except(['create', 'show', 'edit']);
    Route::post('settings/companies/{company}/update', [\App\Http\Controllers\CompanyController::class, 'update'])->name('companies.update.post');
    Route::post('settings/companies/switch/{id}', [\App\Http\Controllers\CompanyController::class, 'switchCompany'])->name('companies.switch');

    // ── Master Data Hub (1 Menu Sidebar -> Redirect ke Tab Pertama sesuai RBAC) ──
    Route::get('/master-data', [\App\Http\Controllers\SettingController::class, 'masterDataRedirect'])->name('master-data.index');

    // ── Master Paket Internet & Tarif ─────────────────────────
    Route::middleware(['permission:menu_internet_packages'])->group(function () {
        Route::patch('internet-packages/{internet_package}/visibility', [\App\Http\Controllers\InternetPackageController::class, 'visibility'])->name('internet-packages.visibility');
        Route::resource('internet-packages', \App\Http\Controllers\InternetPackageController::class)->except(['create', 'show', 'edit']);
        Route::post('internet-packages/{internet_package}/update', [\App\Http\Controllers\InternetPackageController::class, 'update'])->name('internet-packages.update.post');
        Route::post('internet-packages/{internet_package}/delete', [\App\Http\Controllers\InternetPackageController::class, 'destroy'])->name('internet-packages.destroy.post');
    });

    // ── Data Router & RADIUS (Tersedia untuk seluruh ISP / Voucher / Jaringan) ──
    Route::middleware(['company_module:network|customers|vouchers|network_data|dashboard_realtime', 'permission:menu_routers|menu_radius_nas'])->group(function () {
        Route::resource('routers', \App\Http\Controllers\RouterController::class)->except(['create', 'show', 'edit']);
        Route::post('routers/{router}/update', [\App\Http\Controllers\RouterController::class, 'update'])->name('routers.update.post');
        Route::post('routers/{router}/delete', [\App\Http\Controllers\RouterController::class, 'destroy'])->name('routers.destroy.post');
        Route::get('routers/{router}/ping', [\App\Http\Controllers\RouterController::class, 'ping'])->name('routers.ping');
        Route::post('routers/{router}/sync-local-backup', [\App\Http\Controllers\RouterController::class, 'syncLocalBackup'])->name('routers.sync-local-backup');
        Route::post('routers/{router}/failover-mode', [\App\Http\Controllers\RouterController::class, 'toggleFailoverMode'])->name('routers.failover-mode');
        Route::post('routers/{router}/install-watchdog', [\App\Http\Controllers\RouterController::class, 'installWatchdog'])->name('routers.install-watchdog');

        Route::prefix('radius')->name('radius.')->group(function () {
            Route::post('nas/apply', [\App\Http\Controllers\Radius\NasController::class, 'apply'])->name('nas.apply');
            Route::post('nas/sync-all', [\App\Http\Controllers\Radius\NasController::class, 'syncAll'])->name('nas.sync-all');
            Route::resource('nas', \App\Http\Controllers\Radius\NasController::class)->except(['create', 'show', 'edit']);
            Route::post('nas/{nas}/update', [\App\Http\Controllers\Radius\NasController::class, 'update'])->name('nas.update.post');
            Route::post('nas/{nas}/delete', [\App\Http\Controllers\Radius\NasController::class, 'destroy'])->name('nas.destroy.post');
            Route::post('nas/{nas}/regenerate', [\App\Http\Controllers\Radius\NasController::class, 'regenerate'])->name('nas.regenerate');
            Route::get('nas/{nas}/ping', [\App\Http\Controllers\Radius\NasController::class, 'ping'])->name('nas.ping');
            Route::get('nas/{nas}/snmp-script', [\App\Http\Controllers\Radius\NasController::class, 'snmpScript'])->middleware('throttle:30,1')->name('nas.snmp-script');

            Route::get('online-users', [\App\Http\Controllers\Radius\OnlineUserController::class, 'index'])
                ->withoutMiddleware(['permission:menu_routers|menu_radius_nas'])
                ->middleware(['permission:menu_routers|menu_radius_nas|menu_radius_online_users'])
                ->name('online-users.index');
            Route::post('online-users/ont-remote/open', [\App\Http\Controllers\Radius\OntRemoteController::class, 'open'])
                ->middleware('throttle:12,1')->name('online-users.ont-remote.open');
            Route::post('online-users/ont-remote/close', [\App\Http\Controllers\Radius\OntRemoteController::class, 'close'])
                ->middleware('throttle:12,1')->name('online-users.ont-remote.close');
            Route::get('online-users/ont-remote/connect/{nas}', [\App\Http\Controllers\Radius\OntRemoteProxyController::class, 'connect'])
                ->whereNumber('nas')->middleware('throttle:20,1')->name('online-users.ont-remote.connect');
            Route::post('online-users/disconnect', [\App\Http\Controllers\Radius\OnlineUserController::class, 'disconnect'])
                ->withoutMiddleware(['permission:menu_routers|menu_radius_nas', 'company_module:network'])
                ->middleware(['permission:menu_routers|menu_radius_nas|menu_customers_online|customers_active_suspend|menu_vouchers_monitoring|voucher_monitoring_btn_kick'])
                ->name('online-users.disconnect');
            Route::post('online-users/bulk-disconnect', [\App\Http\Controllers\Radius\OnlineUserController::class, 'bulkDisconnect'])
                ->withoutMiddleware(['permission:menu_routers|menu_radius_nas', 'company_module:network'])
                ->middleware(['permission:menu_routers|menu_radius_nas|menu_customers_online|customers_active_suspend|menu_vouchers_monitoring|voucher_monitoring_btn_kick'])
                ->name('online-users.bulk-disconnect');

            Route::get('auth-logs', [\App\Http\Controllers\Radius\AuthLogController::class, 'index'])
                ->withoutMiddleware(['permission:menu_routers|menu_radius_nas'])
                ->middleware(['permission:menu_routers|menu_radius_nas|menu_radius_auth_logs'])
                ->name('auth-logs.index');
            Route::get('auth-logs/export', [\App\Http\Controllers\Radius\AuthLogController::class, 'export'])
                ->withoutMiddleware(['permission:menu_routers|menu_radius_nas'])
                ->middleware(['permission:menu_routers|menu_radius_nas|menu_radius_auth_logs'])
                ->name('auth-logs.export');
            Route::delete('auth-logs/{id}', [\App\Http\Controllers\Radius\AuthLogController::class, 'destroy'])
                ->withoutMiddleware(['permission:menu_routers|menu_radius_nas'])
                ->middleware(['permission:radius_auth_logs_delete'])
                ->name('auth-logs.destroy');
            Route::post('auth-logs/{id}/delete', [\App\Http\Controllers\Radius\AuthLogController::class, 'destroy'])
                ->withoutMiddleware(['permission:menu_routers|menu_radius_nas'])
                ->middleware(['permission:radius_auth_logs_delete'])
                ->name('auth-logs.destroy.post');
            Route::post('auth-logs/bulk-delete', [\App\Http\Controllers\Radius\AuthLogController::class, 'bulkDestroy'])
                ->withoutMiddleware(['permission:menu_routers|menu_radius_nas'])
                ->middleware(['permission:radius_auth_logs_delete'])
                ->name('auth-logs.bulk-destroy');
        });
    });

    // ── Portal Khusus Mitra Afiliasi & Sales ────────────────────
    Route::middleware(['company_module:affiliates', \App\Http\Middleware\EnsureAffiliatePortalAccess::class])->prefix('affiliate')->name('affiliate.')->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\AffiliatePortalController::class, 'dashboard'])->name('dashboard');
        Route::get('/booking/create', [CustomerController::class, 'create'])->name('booking.create');
        Route::post('/booking', [CustomerController::class, 'store'])->name('booking.store');
        Route::post('/bank', [\App\Http\Controllers\AffiliatePortalController::class, 'updateBank'])->name('bank');
        Route::post('/withdraw', [\App\Http\Controllers\AffiliatePortalController::class, 'withdraw'])->name('withdraw');
        Route::post('/register-downline', [\App\Http\Controllers\AffiliatePortalController::class, 'registerDownline'])->middleware('throttle:20,1')->name('register-downline');
    });

    // ── Manajemen Afiliasi & Pengaturan Komisi (Admin) ─────────
    Route::middleware(['company_module:affiliates', 'permission:menu_marketing_affiliates|menu_affiliate_settings|affiliate_tab_settings|menu_affiliate_diagram|affiliate_tab_diagram|menu_affiliate_agents|affiliate_tab_affiliates|menu_affiliate_commissions|affiliate_tab_commissions|menu_affiliate_withdrawals|affiliate_tab_withdrawals'])->prefix('marketing/affiliates')->name('admin.affiliates.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'index'])->name('index');
        Route::post('/settings', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'saveSettings'])->name('settings');
        Route::post('/store', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'storeAffiliate'])->name('store');
        Route::post('/{affiliate}/update-upline', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'updateUpline'])->name('update-upline');
        Route::post('/withdrawals/batch-approve', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'batchApproveWithdrawals'])->name('withdrawals.batch-approve');
        Route::post('/withdrawals/{withdrawal}/approve', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'approveWithdrawal'])->name('withdrawals.approve');
        Route::post('/withdrawals/{withdrawal}/reject', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'rejectWithdrawal'])->name('withdrawals.reject');
        Route::post('/{affiliate}/toggle-status', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'toggleStatus'])->name('toggle-status');
        Route::delete('/{affiliate}', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'destroy'])->name('destroy');
        Route::get('/export', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'export'])->name('export');
        Route::post('/import', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'import'])->name('import');
        Route::get('/template', [\App\Http\Controllers\Admin\AffiliateManagementController::class, 'downloadTemplate'])->name('template');
    });
});
