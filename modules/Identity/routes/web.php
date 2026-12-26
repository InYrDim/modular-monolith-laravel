<?php

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Modules\Identity\Http\Controllers\Settings\ProfileController;
use Modules\Identity\Http\Controllers\Settings\SecurityController;
use Modules\Identity\Http\Controllers\SocialLoginController;
use Modules\Identity\Http\Middleware\ConfirmUserWithoutPassword;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])
        ->middleware(ConfirmUserWithoutPassword::class)
        ->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::post('settings/password', [SecurityController::class, 'store'])
        ->middleware([RequirePassword::class, 'throttle:6,1'])
        ->name('user-password.store');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

Route::prefix('auth/{provider}')->middleware('throttle:social')->group(function () {
    Route::get('redirect', [SocialLoginController::class, 'redirect'])->middleware('guest')->name('social.redirect');
    Route::get('confirm', [SocialLoginController::class, 'confirm'])->middleware('auth')->name('social.confirm');
    Route::get('callback', [SocialLoginController::class, 'callback'])->name('social.callback');
});

if (Features::canManagePasskeys()) {
    Route::get('.well-known/passkey-endpoints', function () {
        return response()->json([
            'enroll' => route('security.edit'),
            'manage' => route('security.edit'),
        ]);
    })->name('well-known.passkeys');
}
