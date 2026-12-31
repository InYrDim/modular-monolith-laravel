<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Shows errors on a page of the application (resources/js/pages/error.tsx)
 * instead of the framework's own.
 *
 * JSON answers, responses made on purpose, and the debug page stay as they are.
 * The page gets no shared props, because reading the current user would fail
 * again when the database is the problem. If the page itself cannot be
 * rendered, the visitor still gets the framework's page.
 */
class ErrorPage
{
    private const array STATUSES = [403, 404, 419, 429, 500, 503];

    public function __invoke(ExceptionResponse $error): ?Response
    {
        if (! $this->shouldReplace($error)) {
            return null;
        }

        return rescue(fn (): Response => $this->render($error));
    }

    private function shouldReplace(ExceptionResponse $error): bool
    {
        $isDebugPage = $error->statusCode() === 500 && config('app.debug');

        return in_array($error->statusCode(), self::STATUSES, true)
            && ! $error->response instanceof JsonResponse
            && ! $error->exception instanceof HttpResponseException
            && ! $isDebugPage;
    }

    private function render(ExceptionResponse $error): Response
    {
        $headers = $error->exception instanceof HttpExceptionInterface ? $error->exception->getHeaders() : [];
        $retryAfter = $headers['Retry-After'] ?? null;

        // An unknown address never reaches the middleware that shares the theme.
        View::share('appearance', $error->request->cookie('appearance') ?? 'system');

        // The page that failed may have shared its props before it did.
        Inertia::flushShared();

        $page = $error->render('error', [
            'status' => $error->statusCode(),
            'retryAfter' => is_numeric($retryAfter) ? (int) $retryAfter : null,
            'retryUrl' => $this->retryUrl($error->request),
        ])->toResponse($error->request);

        $page->headers->add($headers);

        return $page;
    }

    /**
     * The address to try again: the one that failed, or the page with the form
     * when a form was submitted. Always a path on this site, never another host.
     */
    private function retryUrl(Request $request): ?string
    {
        $address = parse_url($request->isMethodSafe() ? $request->getUri() : (string) $request->headers->get('referer'));

        if (! is_array($address) || ($address['host'] ?? null) !== $request->getHost()) {
            return null;
        }

        // Browsers read a path that starts with "//" or "/\" as another host.
        $path = '/'.ltrim($address['path'] ?? '', '/\\');

        return isset($address['query']) ? "{$path}?{$address['query']}" : $path;
    }
}
