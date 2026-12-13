<?php

use Illuminate\Support\Facades\Http;

test('public reads stay on PHP by default', function () {
    Http::fake();
    $this->get('/doc')->assertOk()->assertSee('Documentos');
    Http::assertNothingSent();
});

test('only enabled read routes use Rust and credentials stay in PHP', function () {
    config(['rust.reads' => ['doc', 'turno']]);
    Http::fake(['http://127.0.0.1:8811/doc' => Http::response('Página de prueba', 200, [
        'Content-Type' => 'text/html; charset=utf-8',
        'Set-Cookie' => 'otro=1',
    ])]);
    $this->withToken('synthetic')->withCookie('demo', 'dato')->get('/doc?token=dato')
        ->assertOk()->assertSee('Página de prueba')->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertCookieMissing('otro');
    $this->get('/turno')->assertRedirect();
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->url() === 'http://127.0.0.1:8811/doc'
        && ! $request->hasHeader('Authorization') && ! $request->hasHeader('Cookie'));
});

test('a failed or non HTML read falls back to PHP', function ($code) {
    config(['rust.reads' => ['doc']]);
    Http::fake(['*' => Http::response('Descartar', $code, ['Content-Type' => 'application/json'])]);
    $this->get('/doc')->assertOk()->assertSee('Documentos')->assertDontSee('Descartar');
    Http::assertSentCount(1);
})->with([200, 302, 503]);

test('a connection failure falls back to PHP', function () {
    config(['rust.reads' => ['doc']]);
    Http::fake(['*' => Http::failedConnection()]);
    $this->get('/doc')->assertOk()->assertSee('Documentos');
    Http::assertSentCount(1);
});
