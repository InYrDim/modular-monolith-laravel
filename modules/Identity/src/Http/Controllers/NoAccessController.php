<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Support\Access;

class NoAccessController
{
    /**
     * Tell a user without a role why they see nothing.
     */
    public function __invoke(Request $request, Access $access): Response|RedirectResponse
    {
        if ($access->admits($request->user())) {
            return redirect(config()->string('fortify.home'));
        }

        return Inertia::render('auth/no-access');
    }
}
