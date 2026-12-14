<?php

it('boots and serves the login redirect', function () {
    $this->get('/')->assertRedirect('/login');
})->todo();

it('reads integration modes from config', function () {
    expect(config('bpjs.mode'))->toBe('mock');
    expect(config('satusehat.mode'))->toBe('mock');
});
