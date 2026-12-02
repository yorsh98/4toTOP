<?php

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Volt\Volt;

/**
 * H4: las peticiones que cambian estado con un Origin ajeno se rechazan con 403.
 *
 * El CSRF de Laravel se omite en tests, así que cualquier 403 viene de la validación de Origin.
 */
beforeEach(function () {
    $this->hits = 0;

    Route::middleware('web')->match(['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], '/_h4-probe', function () {
        $this->hits++;

        return response('ok');
    });
});

function h4Server(?string $origin): array
{
    return $origin === null ? [] : ['HTTP_ORIGIN' => $origin];
}

it('lets legitimate state changing requests through', function (string $method, string $base, ?string $origin) {
    $this->call($method, $base.'/_h4-probe', server: h4Server($origin))->assertOk();

    expect($this->hits)->toBe(1);
})->with(['POST', 'PUT', 'PATCH', 'DELETE'])->with([
    'mismo host' => ['http://localhost', 'http://localhost'],
    'nombre de intranet distinto de APP_URL' => ['http://intranet.pjud.local', 'http://intranet.pjud.local'],
    'acceso por IP' => ['http://10.13.4.20', 'http://10.13.4.20'],
    'puerto no estandar' => ['http://10.13.4.20:8080', 'http://10.13.4.20:8080'],
    'https' => ['https://intranet.local', 'https://intranet.local'],
    'puerto 80 explicito' => ['http://intranet.local', 'http://intranet.local:80'],
    'puerto 443 explicito' => ['https://intranet.local', 'https://intranet.local:443'],
    'mayusculas' => ['http://intranet.local', 'HTTP://Intranet.LOCAL'],
    'IPv6 con puerto' => ['http://[::1]:8000', 'http://[::1]:8000'],
    'sin Origin' => ['http://localhost', null],
]);

it('rejects hostile origins before the route runs', function (string $method, string $origin) {
    $this->call($method, 'http://127.0.0.1:8000/_h4-probe', server: h4Server($origin))->assertForbidden();

    expect($this->hits)->toBe(0);
})->with(['POST', 'PUT', 'PATCH', 'DELETE'])->with([
    'otro host' => 'http://evil.test',
    'mismo host otro puerto' => 'http://127.0.0.1:9000',
    'mismo host sin puerto' => 'http://127.0.0.1',
    'otro esquema' => 'https://127.0.0.1:8000',
    'subdominio' => 'http://sub.127.0.0.1:8000',
    'sufijo enganoso' => 'http://127.0.0.1.evil.test:8000',
    'credenciales enganosas' => 'http://127.0.0.1:8000@evil.test',
    'null' => 'null',
    'basura' => 'no-es-un-origen',
]);

it('rejects a parent domain or lookalike prefix of the request host', function (string $origin) {
    $this->call('POST', 'http://intranet.pjud.local/_h4-probe', server: h4Server($origin))->assertForbidden();
})->with(['http://pjud.local', 'http://evilintranet.pjud.local', 'http://intranet.pjud.local.evil.test']);

it('compares against the request itself and not APP_URL', function () {
    config(['app.url' => 'http://configurada.local']);

    $this->call('POST', 'http://10.0.0.5/_h4-probe', server: h4Server('http://configurada.local'))->assertForbidden();
});

it('does not affect safe methods with a foreign origin', function (string $method) {
    foreach (['http://evil.test', 'null'] as $origin) {
        $this->call($method, 'http://localhost/_h4-probe', server: h4Server($origin))->assertSuccessful();
    }
})->with(['GET', 'HEAD', 'OPTIONS']);

function h4Update($test, string $origin)
{
    $snapshot = Volt::test('pages.auth.forgot-password')->snapshot;

    return $test->call('POST', 'http://localhost/livewire/update', server: [
        'HTTP_ORIGIN' => $origin,
        'HTTP_X_LIVEWIRE' => 'true',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
    ], content: json_encode(['components' => [[
        'snapshot' => json_encode($snapshot),
        'updates' => ['email' => 'a@b.cl'],
        'calls' => [],
    ]]]));
}

it('accepts /livewire/update from the same origin', function () {
    h4Update($this, 'http://localhost')->assertOk()->assertJsonStructure(['components']);
});

it('rejects /livewire/update from a foreign origin', function (string $origin) {
    h4Update($this, $origin)->assertForbidden();
})->with(['http://evil.test', 'null', 'http://localhost:8080']);

function h4Upload($test, string $origin)
{
    Storage::fake('tmp-for-tests');

    $url = 'http://localhost'.URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), absolute: false);

    return $test->actingAs(User::factory()->create())->call(
        'POST',
        $url,
        files: ['files' => [UploadedFile::fake()->create('a.pdf', 1)]],
        server: ['HTTP_ORIGIN' => $origin, 'HTTP_ACCEPT' => 'application/json'],
    );
}

it('accepts a livewire upload from the same origin', function () {
    h4Upload($this, 'http://localhost')->assertOk()->assertJsonStructure(['paths']);
});

it('rejects a livewire upload from a foreign origin', function () {
    h4Upload($this, 'http://evil.test')->assertForbidden();

    expect(Storage::disk('tmp-for-tests')->allFiles())->toBeEmpty();
});

it('keeps the CSRF middleware in the web group without new exceptions', function () {
    expect(app('router')->getMiddlewareGroups()['web'])->toContain(PreventRequestForgery::class);

    $csrf = app(PreventRequestForgery::class);

    expect($csrf->getExcludedPaths())->toBeEmpty();
});

it('does not send a referrer policy that would turn the origin of own forms into null', function () {
    $policy = $this->get('/login')->assertOk()->headers->get('Referrer-Policy');

    expect($policy)->not->toBe('no-referrer');
});
