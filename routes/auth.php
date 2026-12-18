<?php

use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:10,1');
});

// Pendaftaran Mandiri Mitra Reseller & Biller (Public / Admin Preview)
Route::get('/register-reseller', [\App\Http\Controllers\Auth\RegisterResellerController::class, 'create'])->name('register-reseller');
Route::post('/register-reseller', [\App\Http\Controllers\Auth\RegisterResellerController::class, 'store'])->middleware('throttle:10,1')->name('register-reseller.store');
Route::get('/register-reseller/success', [\App\Http\Controllers\Auth\RegisterResellerController::class, 'success'])->name('register-reseller.success');

// Pendaftaran Mandiri Mitra Marketing & Afiliasi (Public)
Route::get('/register-affiliate', [\App\Http\Controllers\Auth\RegisterAffiliateController::class, 'create'])->name('register-affiliate');
Route::post('/register-affiliate', [\App\Http\Controllers\Auth\RegisterAffiliateController::class, 'store'])->middleware('throttle:10,1')->name('register-affiliate.store');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
});
