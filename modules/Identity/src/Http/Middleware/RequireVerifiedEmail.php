<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asks for a verified email before someone turns on two-factor authentication or adds a passkey.
 *
 * Otherwise someone could do that with an address they do not own, and its owner could
 * not take the account back with a password reset.
 *
 * It runs on every Fortify route (config/fortify.php), and leaves the others alone.
 */
class RequireVerifiedEmail
{
    private const ROUTES = [
        'two-factor.enable',
        'two-factor.confirm',
        'passkey.registration-options',
        'passkey.store',
    ];

    public function __construct(private readonly EnsureEmailIsVerified $ensureEmailIsVerified) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $request->routeIs(self::ROUTES)
            ? $this->ensureEmailIsVerified->handle($request, $next)
            : $next($request);
    }
}
