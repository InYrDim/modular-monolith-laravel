<?php

use Illuminate\Http\Request;
use Modules\Identity\Models\User;

// Outside the testing environment TrustHosts stores its hosts statically, which would leak into later tests.
afterEach(fn () => Request::setTrustedHosts([]));

dataset('log viewer endpoints', [
    'page' => '/log-viewer',
    'api' => '/log-viewer/api/folders',
]);

test('guests can open the log viewer locally', function (string $uri) {
    $this->app->detectEnvironment(fn (): string => 'local');

    $this->get($uri)->assertOk();
})->with('log viewer endpoints');

test('guests cannot open the log viewer outside local', function (string $environment, string $uri) {
    $this->app->detectEnvironment(fn (): string => $environment);

    $this->get($uri)->assertForbidden();
})->with(['staging', 'production'])->with('log viewer endpoints');

test('authenticated users cannot open the log viewer outside local by default', function (string $uri) {
    $this->app->detectEnvironment(fn (): string => 'staging');

    $this->actingAs(User::factory()->create())->get($uri)->assertForbidden();
})->with('log viewer endpoints');
