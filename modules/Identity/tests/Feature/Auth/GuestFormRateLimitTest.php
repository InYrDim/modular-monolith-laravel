<?php

use Laravel\Fortify\Features;

beforeEach(function () {
    $this->useSingleShape();
});

dataset('guest forms', [
    'registration' => ['register.store', Features::registration()],
    'password reset link' => ['password.email', Features::resetPasswords()],
    'password reset' => ['password.update', Features::resetPasswords()],
]);

test('guest forms are rate limited', function (string $route, string $feature) {
    $this->skipUnlessFortifyHas($feature);

    foreach (range(1, 10) as $attempt) {
        $this->post(route($route))->assertSessionHasErrors('email');
    }

    $this->post(route($route))->assertTooManyRequests();
})->with('guest forms');

test('one address using up a form does not block another address or the other pages', function () {
    $this->skipUnlessFortifyHas(Features::registration());
    $this->skipUnlessFortifyHas(Features::resetPasswords());

    foreach (range(1, 11) as $attempt) {
        $this->post(route('register.store'));
    }

    $this->get(route('register'))->assertOk();
    $this->post(route('password.email'))->assertSessionHasErrors('email');
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
        ->post(route('register.store'))
        ->assertSessionHasErrors('email');
});
