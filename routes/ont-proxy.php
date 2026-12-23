<?php

use App\Http\Controllers\Radius\OntRemoteProxyController;
use Illuminate\Support\Facades\Route;

// Register BEFORE general web routes. The isolated host must never serve the admin app.
$ontProxyHost = parse_url((string) config('ont_remote.proxy_origin'), PHP_URL_HOST);
$appHosts = array_merge([parse_url((string) config('app.url'), PHP_URL_HOST)], array_keys((array) config('company_domains.hosts', [])));
if (!is_string($ontProxyHost) || !preg_match('/^[a-z0-9.-]+$/D', $ontProxyHost) || in_array($ontProxyHost, $appHosts, true)) $ontProxyHost = 'ont-proxy.invalid';
Route::domain($ontProxyHost)->withoutMiddleware('web')->middleware('throttle:240,1')->group(function () {
    Route::get('/_vizbill/connect', [OntRemoteProxyController::class, 'exchange'])->name('ont-proxy.exchange');
    Route::any('/{path?}', [OntRemoteProxyController::class, 'proxy'])->where('path', '.*')->name('ont-proxy.request');
});
