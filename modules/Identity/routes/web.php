<?php

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Features;
use Modules\Identity\Http\Controllers\AcceptInvitationController;
use Modules\Identity\Http\Controllers\InvitationController;
use Modules\Identity\Http\Controllers\MemberController;
use Modules\Identity\Http\Controllers\NoAccessController;
use Modules\Identity\Http\Controllers\Settings\ProfileController;
use Modules\Identity\Http\Controllers\Settings\SecurityController;
use Modules\Identity\Http\Controllers\SocialLoginController;
use Modules\Identity\Http\Controllers\SuperadminController;
use Modules\Identity\Http\Middleware\ConfirmUserWithoutPassword;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('no-access', NoAccessController::class)->name('access.none');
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

// Changing or removing a record is decided by its policy, which also hides other tenants.
Route::middleware(['auth', 'verified', 'tenant'])->group(function () {
    Route::get('users', [MemberController::class, 'index'])->middleware('can:users.view')->name('users.index');
    Route::patch('users/{membership}', [MemberController::class, 'update'])->name('users.update');
    Route::delete('users/{membership}', [MemberController::class, 'destroy'])->name('users.destroy');

    Route::post('invitations', [InvitationController::class, 'store'])
        ->middleware(['can:users.manage', 'throttle:invitations'])
        ->name('invitations.store');
    Route::post('invitations/{invitation}/resend', [InvitationController::class, 'resend'])
        ->middleware('throttle:invitations')
        ->name('invitations.resend');
    Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');
});

Route::middleware(['auth', 'verified', 'can:superadmin', RequirePassword::class])->group(function () {
    Route::post('superadmins', [SuperadminController::class, 'store'])
        ->middleware('throttle:invitations')
        ->name('superadmins.store');
    Route::delete('superadmins/{user}', [SuperadminController::class, 'destroy'])->name('superadmins.destroy');
});

Route::prefix('invitations/{token}')->middleware('throttle:invitation-links')->group(function () {
    Route::get('/', [AcceptInvitationController::class, 'show'])->name('invitations.show');
    Route::post('accept', [AcceptInvitationController::class, 'store'])->name('invitations.accept');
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
