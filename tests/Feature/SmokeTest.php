<?php

it('boots and serves the login redirect', function () {
    $this->get('/')->assertRedirect('/login');
});

it('reads integration modes from config', function () {
    expect(config('bpjs.mode'))->toBe('mock');
    expect(config('satusehat.mode'))->toBe('mock');
});

it('runs in the Asia/Jakarta timezone', function () {
    expect(config('app.timezone'))->toBe('Asia/Jakarta')
        ->and(now()->timezoneName)->toBe('Asia/Jakarta');
});
