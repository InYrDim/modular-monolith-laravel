<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Identity\Support\Registration;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hides the registration page while registration is closed.
 *
 * It runs on every Fortify route (config/fortify.php), and leaves the others alone.
 * The routes always exist, because the frontend imports them.
 */
class RequireOpenRegistration
{
    public function __construct(private readonly Registration $registration) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->routeIs('register', 'register.*') && ! $this->registration->isOpen(), 404);

        return $next($request);
    }
}
