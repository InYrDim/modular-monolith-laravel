<?php

namespace Modules\Identity\Http\Controllers\Settings;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;
use Modules\Identity\Actions\CancelEmailChange;
use Modules\Identity\Http\Requests\Settings\PasswordSetRequest;
use Modules\Identity\Http\Requests\Settings\PasswordUpdateRequest;
use Modules\Identity\Http\Requests\Settings\TwoFactorAuthenticationRequest;

class SecurityController
{
    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $props = [
            'hasPassword' => $request->user()->hasPassword(),
            'canManageTwoFactor' => Features::canManageTwoFactorAuthentication(),
            'canManagePasskeys' => Features::canManagePasskeys(),
            'passkeys' => Features::canManagePasskeys()
                ? $request->user()
                    ->passkeys()
                    ->select(['id', 'name', 'credential', 'created_at', 'last_used_at'])
                    ->latest()
                    ->get()
                    ->map(fn ($passkey) => [
                        'id' => $passkey->id,
                        'name' => $passkey->name,
                        'authenticator' => $passkey->authenticator,
                        'created_at_diff' => $passkey->created_at->diffForHumans(),
                        'last_used_at_diff' => $passkey->last_used_at?->diffForHumans(),
                        'destroy_url' => route('passkey.destroy', $passkey, absolute: false),
                    ])
                    ->values()
                    ->all()
                : [],
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ];

        if (Features::canManageTwoFactorAuthentication()) {
            $request->ensureStateIsValid();

            $props['twoFactorEnabled'] = $request->user()->hasEnabledTwoFactorAuthentication();
            $props['requiresConfirmation'] = Features::optionEnabled(Features::twoFactorAuthentication(), 'confirm');
        }

        return Inertia::render('settings/security', $props);
    }

    /**
     * Set the first password of a user who signed up through a social provider,
     * and log out their other devices.
     */
    public function store(PasswordSetRequest $request, CancelEmailChange $cancelEmailChange): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->validated('password'),
        ]);
        $cancelEmailChange->handle($request->user());

        // Ties this session to the new password; sessions without it are logged out.
        Auth::login($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password set.')]);

        return back();
    }

    /**
     * Update the user's password and log out their other devices.
     */
    public function update(PasswordUpdateRequest $request, CancelEmailChange $cancelEmailChange): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password,
        ]);
        $cancelEmailChange->handle($request->user());

        Auth::logoutOtherDevices($request->password);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }
}
