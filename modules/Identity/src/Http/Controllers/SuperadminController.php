<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Identity\Actions\RemoveSuperadmin;
use Modules\Identity\Actions\SendInvitation;
use Modules\Identity\Http\Requests\Access\SuperadminStoreRequest;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;

class SuperadminController
{
    /**
     * Invite someone to become a superadmin.
     */
    public function store(SuperadminStoreRequest $request, SendInvitation $sendInvitation): RedirectResponse
    {
        $sendInvitation->handle(null, $request->validated('email'), Invitation::SUPERADMIN, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent.')]);

        return back(fallback: route('users.index'));
    }

    /**
     * Take the superadmin rights of a user away.
     */
    public function destroy(Request $request, User $user, RemoveSuperadmin $removeSuperadmin): RedirectResponse
    {
        $removeSuperadmin->handle($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Superadmin removed.')]);

        return $user->is($request->user())
            ? redirect(config()->string('fortify.home'))
            : back(fallback: route('users.index'));
    }
}
