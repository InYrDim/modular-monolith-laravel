<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Identity\Actions\SendInvitation;
use Modules\Identity\Http\Requests\Access\InvitationStoreRequest;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Support\TenantContext;
use Symfony\Component\HttpFoundation\Response;

class InvitationController
{
    /**
     * Invite someone to the current tenant.
     */
    public function store(InvitationStoreRequest $request, SendInvitation $sendInvitation, TenantContext $tenants): RedirectResponse
    {
        $sendInvitation->handle(
            $tenants->id(),
            $request->validated('email'),
            $request->validated('role'),
            $request->user(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent.')]);

        return back(fallback: route('users.index'));
    }

    /**
     * Send an invitation again. The previous link stops working.
     */
    public function resend(
        Request $request,
        Invitation $invitation,
        SendInvitation $sendInvitation,
        RequirePassword $requirePassword,
    ): Response {
        Gate::authorize('update', $invitation);

        $resend = function () use ($request, $invitation, $sendInvitation): RedirectResponse {
            $sendInvitation->handle($invitation->tenant_id, $invitation->email, $invitation->role, $request->user());

            Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation sent again.')]);

            return back(fallback: route('users.index'));
        };

        // A new link for a superadmin counts as inviting one.
        return $invitation->isForSuperadmin() ? $requirePassword->handle($request, $resend) : $resend();
    }

    /**
     * Withdraw an invitation. Its link stops working.
     */
    public function destroy(Invitation $invitation): RedirectResponse
    {
        Gate::authorize('delete', $invitation);

        $invitation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation withdrawn.')]);

        return back(fallback: route('users.index'));
    }
}
