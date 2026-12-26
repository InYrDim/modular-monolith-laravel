<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asks for a recent confirmation from users who have no password to type.
 *
 * Users with a password prove themselves in the form request instead.
 */
class ConfirmUserWithoutPassword
{
    public function __construct(private readonly RequirePassword $requirePassword) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->hasPassword()) {
            return $next($request);
        }

        return $this->requirePassword->handle($request, $next);
    }
}
