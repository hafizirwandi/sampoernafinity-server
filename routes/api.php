<?php

use App\Http\Controllers\Api\AppVersionController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\GiftController;
use App\Http\Controllers\Api\LiveSessionController;
use App\Http\Controllers\Api\MidtransNotificationController;
use App\Http\Controllers\Api\OverlayTemplateController;
use App\Http\Controllers\Api\PackageController;
use App\Http\Controllers\Api\PaymentController;
use Illuminate\Support\Facades\Route;

// Version check is always reachable, even for builds below min_version,
// so an outdated app can still find out it needs to update.
Route::get('/app/version', [AppVersionController::class, 'show'])->name('api.app.version');

// Token-based auth for the desktop app (Electron). Separate from the web
// session guard used by the browser/Livewire area.
Route::post('/login', [AuthController::class, 'login'])->name('api.login');

// Midtrans server-to-server payment notification (signature-verified in the
// controller, so no auth middleware).
Route::post('/midtrans/notification', MidtransNotificationController::class)->name('api.midtrans.notification');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'me'])->name('api.user');
    Route::post('/logout', [AuthController::class, 'logout'])->name('api.logout');

    Route::get('/gifts', [GiftController::class, 'index'])->name('api.gifts');

    Route::get('/packages', [PackageController::class, 'index'])->name('api.packages');
    Route::get('/billing', [BillingController::class, 'index'])->name('api.billing');
    Route::post('/live-sessions/sync', [LiveSessionController::class, 'sync'])->middleware('throttle:30,1')->name('api.live-sessions.sync');
    Route::get('/overlay-templates', [OverlayTemplateController::class, 'index'])->name('api.overlay-templates');
    Route::post('/payments', [PaymentController::class, 'store'])->middleware('throttle:10,1')->name('api.payments.store');
    Route::get('/payments/{orderId}', [PaymentController::class, 'show'])->name('api.payments.show');
});
