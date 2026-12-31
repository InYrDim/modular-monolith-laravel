<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Modules\Identity\Actions\AcceptInvitation;
use Modules\Identity\Actions\RegisterInvitedUser;
use Modules\Identity\Models\Invitation;
use Modules\Identity\Models\User;
use Modules\Identity\Support\AccessRules;
use Modules\Identity\Support\OpenedInvitation;
use Modules\Identity\Support\SocialProviders;
use Modules\Identity\Support\TenantSelection;
use Symfony\Component\HttpFoundation\Response;

class AcceptInvitationController
{
    /**
     * Show an invitation. Mail scanners open links too, so this accepts nothing.
     */
    public function show(
        Request $request,
        string $token,
        OpenedInvitation $opened,
        SocialProviders $providers,
        AccessRules $rules,
    ): Response {
        $invitation = Invitation::findByToken($token);
        $user = $request->user();

        if ($invitation !== null && $user === null) {
            // Come back here after a login, with a password or through a provider.
            redirect()->setIntendedUrl(route('invitations.show', $token));
            $opened->remember($token);
        }

        return Inertia::render('auth/accept-invitation', [
            'state' => $this->state($invitation, $user),
            'email' => $invitation?->email,
            'role' => $invitation?->role,
            'tenant' => $rules->hasTenants() ? $invitation?->tenant?->name : null,
            'invitedBy' => $invitation?->inviter?->name,
            'acceptUrl' => route('invitations.accept', $token, absolute: false),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'socialProviders' => $providers->loginButtons(),
        ])->toResponse($request)->setStatusCode($invitation === null ? 404 : 200);
    }

    /**
     * Accept an invitation, and create the account when there is none.
     */
    public function store(
        Request $request,
        string $token,
        AcceptInvitation $acceptInvitation,
        RegisterInvitedUser $registerUser,
        OpenedInvitation $opened,
        TenantSelection $selection,
        AccessRules $rules,
    ): RedirectResponse {
        $invitation = Invitation::findByToken($token);
        $user = $request->user();

        switch ($this->state($invitation, $user)) {
            case 'accept':
                $acceptInvitation->handle($user, $token);
                break;
            case 'register':
                $user = $registerUser->handle($invitation, $token, $request->only(['name', 'password', 'password_confirmation']));

                event(new Registered($user));
                app(StatefulGuard::class)->login($user);
                $request->session()->regenerate();
                break;
            case 'login':
                return to_route('login');
            case 'wrong-account':
                throw new AuthorizationException;
            default:
                return to_route('invitations.show', $token);
        }

        // Superadmins stay outside, because entering a tenant has to be recorded.
        if ($rules->hasTenants() && $invitation->tenant !== null && ! $user->isSuperadmin()) {
            $selection->select($user, $invitation->tenant);
        }

        $opened->forget();
        $request->session()->forget('url.intended');

        return redirect(config()->string('fortify.home'));
    }

    /**
     * Decide what the visitor has to do.
     *
     * @return 'invalid'|'accept'|'wrong-account'|'login'|'register'
     */
    private function state(?Invitation $invitation, ?User $user): string
    {
        return match (true) {
            $invitation === null => 'invalid',
            $user !== null => $user->email === $invitation->email ? 'accept' : 'wrong-account',
            User::findByEmail($invitation->email) !== null => 'login',
            default => 'register',
        };
    }
}
