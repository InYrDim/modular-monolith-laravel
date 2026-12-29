<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['app.debug' => false]);

    Route::middleware('web')->group(function () {
        Route::get('/_test/abort/{status}', fn (int $status) => abort($status));
        Route::get('/_test/crash', fn () => throw new RuntimeException('database password is hunter2'));
        Route::get('/_test/custom', fn () => abort(response('A response made on purpose', 403)));
        Route::post('/_test/form', fn () => abort(429));
        Route::get('/_test/limited', fn () => 'ok')->middleware('throttle:1,1');
    });
});

it('shows the error page', function (int $status) {
    $this->get("/_test/abort/{$status}")
        ->assertStatus($status)
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->where('status', $status)
            ->where('retryAfter', null));
})->with([403, 404, 419, 429, 500, 503]);

it('shows the error page for an unknown address', function () {
    $this->get('/does-not-exist')
        ->assertNotFound()
        ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 404));
});

it('leaves out the props that other pages share', function () {
    $this->get('/_test/abort/500')
        ->assertInertia(fn (Assert $page) => $page
            ->component('error')
            ->missing('auth')
            ->missing('canRegister')
            ->missing('tenancy'));
});

it('answers an Inertia visit with the error page', function () {
    $this->get('/does-not-exist', [
        'X-Inertia' => 'true',
        'X-Requested-With' => 'XMLHttpRequest',
        'Accept' => 'text/html, application/xhtml+xml',
    ])
        ->assertNotFound()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'error');
});

it('tells a rate limited visitor when to try again', function () {
    $this->freezeTime();

    $this->get('/_test/limited')->assertOk();

    $this->get('/_test/limited')
        ->assertTooManyRequests()
        ->assertHeader('Retry-After', '60')
        ->assertInertia(fn (Assert $page) => $page->component('error')->where('retryAfter', 60));
});

it('leads back to the form that was submitted', function () {
    $this->from(url('/sign-up?plan=pro'))->post('/_test/form')
        ->assertTooManyRequests()
        ->assertInertia(fn (Assert $page) => $page->where('retryUrl', '/sign-up?plan=pro'));
});

it('never leads to another site', function (?string $referer) {
    $this->post('/_test/form', [], array_filter(['referer' => $referer]))
        ->assertTooManyRequests()
        ->assertInertia(fn (Assert $page) => $page->where('retryUrl', null));
})->with([
    'another host' => 'https://evil.example/sign-up',
    'no referer' => null,
    'an unreadable referer' => 'http:///',
]);

it('retries an address on this site', function (string $address, string $retryUrl) {
    $this->get($address)->assertInertia(fn (Assert $page) => $page->where('retryUrl', $retryUrl));
})->with([
    'with a query' => ['/_test/abort/500?page=2', '/_test/abort/500?page=2'],
    'that looks like another host' => ['http://localhost//evil.example/x', '/evil.example/x'],
]);

it('hides the details of a crash', function () {
    $this->get('/_test/crash')
        ->assertInternalServerError()
        ->assertDontSee('hunter2')
        ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 500));
});

it('keeps the debug page for a crash while debugging', function () {
    config(['app.debug' => true]);

    $this->get('/_test/crash')
        ->assertInternalServerError()
        ->assertSee('hunter2')
        ->assertDontSee('"component":"error"', false);
});

it('answers a JSON request with JSON', function () {
    $this->getJson('/_test/abort/404')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonStructure(['message'])
        ->assertJsonMissingPath('component');
});

it('leaves a response made on purpose alone', function () {
    $this->get('/_test/custom')->assertForbidden()->assertContent('A response made on purpose');
});

it('works while the database that stores sessions is down', function () {
    config([
        'database.connections.down' => ['driver' => 'sqlite', 'database' => '/does/not/exist.sqlite'],
        'session.driver' => 'database',
        'session.connection' => 'down',
    ]);

    $this->get(route('home'))
        ->assertInternalServerError()
        ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 500));
});

it('falls back to the framework page when it cannot be rendered', function () {
    View::composer('app', fn () => throw new RuntimeException('The build is missing.'));

    $this->get('/does-not-exist')->assertNotFound()->assertSee('Not Found');
});

it('uses the theme the visitor chose', function () {
    $this->withUnencryptedCookie('appearance', 'dark')
        ->get('/does-not-exist')
        ->assertNotFound()
        ->assertSee('class="dark"', false);
});
