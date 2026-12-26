<?php

namespace Modules\Identity\Actions\Fortify;

use Illuminate\Http\Request;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Features;
use Modules\Identity\Models\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a social login through the same two-factor challenge as a password login.
 */
class ChallengeSocialLogin extends RedirectIfTwoFactorAuthenticatable
{
    /**
     * Get the redirect to the challenge, or null when the user does not need one.
     */
    public function challenge(Request $request, User $user): ?Response
    {
        if (! Features::canManageTwoFactorAuthentication() || ! $user->hasEnabledTwoFactorAuthentication()) {
            return null;
        }

        return $this->twoFactorChallengeResponse($request, $user);
    }
}
