<?php

namespace Modules\Identity\Http\Controllers\Settings;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Actions\ChangeEmail;
use Modules\Identity\Actions\DeleteUser;
use Modules\Identity\Http\Requests\Settings\ProfileDeleteRequest;
use Modules\Identity\Http\Requests\Settings\ProfileUpdateRequest;

class ProfileController
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'hasPassword' => $request->user()->hasPassword(),
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     *
     * A new email may have to be confirmed first; see ChangeEmail.
     */
    public function update(ProfileUpdateRequest $request, ChangeEmail $changeEmail): RedirectResponse
    {
        $email = $request->validated('email');
        $waitsForConfirmation = $request->changesEmail() && ! $changeEmail->handle($request->user(), $email);

        $request->user()->update($request->safe()->except(['email', 'current_password']));

        Inertia::flash('toast', ['type' => 'success', 'message' => $waitsForConfirmation
            ? __('Open the link we sent to :email to change your email.', ['email' => $email])
            : __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request, DeleteUser $deleteUser): RedirectResponse
    {
        $deleteUser->handle($request->user());

        // Not logout(), because that saves a new remember token and would restore the user.
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
