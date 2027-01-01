<?php

namespace Modules\Identity\Http\Controllers\Settings;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Identity\Actions\CancelEmailChange;
use Modules\Identity\Actions\ConfirmEmailChange;

/**
 * Finishes or withdraws a change of the email that waits for confirmation.
 */
class EmailChangeController
{
    /**
     * Open the link that was sent to the new address.
     */
    public function confirm(Request $request, ConfirmEmailChange $confirmEmailChange, string $id, string $hash): RedirectResponse
    {
        abort_unless(hash_equals((string) $request->user()->id, $id), 403);

        try {
            $toast = $confirmEmailChange->handle($request->user(), $hash)
                ? ['type' => 'success', 'message' => __('Email address changed.')]
                : ['type' => 'error', 'message' => __('This link no longer works. Change your email again to get a new one.')];
        } catch (UniqueConstraintViolationException) {
            $toast = ['type' => 'error', 'message' => __('Your email was not changed, because that address already has an account.')];
        }

        Inertia::flash('toast', $toast);

        return to_route('profile.edit');
    }

    /**
     * Keep the current email.
     */
    public function destroy(Request $request, CancelEmailChange $cancelEmailChange): RedirectResponse
    {
        $cancelEmailChange->handle($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Email change cancelled.')]);

        return to_route('profile.edit');
    }
}
