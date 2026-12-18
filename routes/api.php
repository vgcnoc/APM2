<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\BookingController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Endpoint untuk menerima data booking dari aplikasi lain (Membutuhkan Token)
Route::middleware(['auth:sanctum', 'throttle:60,1'])->post('/customers/booking', [BookingController::class, 'store']);

// Webhook Callback Payment Gateway (Tripay, Midtrans, dll)
Route::post('/payment-gateway/callback', [\App\Http\Controllers\PaymentGatewayController::class, 'callback'])->name('api.payment-gateway.callback');

// Webhook Callback Xendit Disbursement (Auto Transfer Payroll)
Route::post('/webhooks/xendit/disbursement', [\App\Http\Controllers\PayrollController::class, 'handleXenditWebhook'])->name('api.xendit.webhook');

// Webhook Callback Flip for Business (Auto Transfer Payroll)
Route::post('/webhooks/flip/disbursement', [\App\Http\Controllers\PayrollController::class, 'handleFlipWebhook'])->name('api.flip.webhook');

// Webhook Callback Duitku Disbursement (Auto Transfer Payroll)
Route::post('/webhooks/duitku/disbursement', [\App\Http\Controllers\PayrollController::class, 'handleDuitkuWebhook'])->name('api.duitku.webhook');

