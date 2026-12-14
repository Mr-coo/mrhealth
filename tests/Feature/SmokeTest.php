<?php

it('boots and serves the login redirect', function () {
    $this->get('/')->assertRedirect('/login');
});

it('reads integration modes from config', function () {
    expect(config('bpjs.mode'))->toBe('mock');
    expect(config('satusehat.mode'))->toBe('mock');
});
