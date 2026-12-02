<?php

use App\Models\User;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Volt\Volt;

/**
 * Un navegador que alcanza un bloqueo no puede entrar con otro email mientras dure.
 *
 * Cada "navegador" es una cookie de sesión propia contra /login y /livewire/update reales.
 */
beforeEach(function () {
    $this->freezeTime();
    app()->setLocale('es');
});

function lockBrowser(): string
{
    return Str::random(40);
}

function lockAs($test, string $browser, string $ip)
{
    return $test->withServerVariables(['REMOTE_ADDR' => $ip])
        ->withCredentials()
        ->withCookie(config('session.cookie'), $browser);
}

/** Carga (o recarga) /login y devuelve el snapshot del formulario. */
function lockPage($test, string $browser, string $ip = '10.0.0.1'): array
{
    $html = lockAs($test, $browser, $ip)->get('/login')->assertOk()->getContent();

    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    $snapshot = collect($matches[1])
        ->map(fn ($raw) => html_entity_decode($raw, ENT_QUOTES))
        ->first(fn ($json) => json_decode($json, true)['memo']['name'] === 'pages.auth.login');

    return ['html' => $html, 'snapshot' => $snapshot, 'seconds' => json_decode($snapshot, true)['data']['lockSeconds'] ?? null];
}

/** @return array{ok: bool, error: ?string, seconds: ?int, html: string} */
function lockLogin($test, string $browser, string $email, string $password = 'password', string $ip = '10.0.0.1'): array
{
    $snapshot = lockPage($test, $browser, $ip)['snapshot'];

    $response = lockAs($test, $browser, $ip)->postJson('/livewire/update', ['components' => [[
        'snapshot' => $snapshot,
        'updates' => ['form.email' => $email, 'form.password' => $password],
        'calls' => [['path' => '', 'method' => 'login', 'params' => []]],
    ]]], ['X-Livewire' => 'true'])->assertOk();

    $after = json_decode($response->json('components.0.snapshot'), true);
    $ok = Auth::check();

    if ($ok) {
        Auth::logout();
    }

    return [
        'ok' => $ok,
        'error' => $after['memo']['errors']['form.email'][0] ?? null,
        'seconds' => $after['data']['lockSeconds'] ?? null,
        'html' => $response->json('components.0.effects.html') ?? '',
    ];
}

function lockMessage(int $seconds): string
{
    return trans('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]);
}

function lockByEmail($test, string $browser, string $email = 'nadie@x.test', string $ip = '10.0.0.1'): array
{
    foreach (range(1, 5) as $i) {
        $result = lockLogin($test, $browser, $email, 'mala', $ip);
    }

    return $result;
}

it('rejects a correct login with another email from the blocked browser without trying credentials', function () {
    $user = User::factory()->create();
    $browser = lockBrowser();
    lockByEmail($this, $browser);

    Event::fake([Attempting::class]);

    $result = lockLogin($this, $browser, $user->email);

    expect($result['ok'])->toBeFalse()
        ->and($result['error'])->toBe(lockMessage(60))
        ->and($result['seconds'])->toBe(60);
    Event::assertNotDispatched(Attempting::class);
});

it('reports the block on the fifth failure itself, not on the fourth', function () {
    $browser = lockBrowser();

    foreach (range(1, 4) as $i) {
        expect(lockLogin($this, $browser, 'nadie@x.test', 'mala')['seconds'])->toBe(0);
    }

    $fifth = lockLogin($this, $browser, 'NADIE@X.test', 'mala');

    expect($fifth['seconds'])->toBe(60)
        ->and($fifth['error'])->toBe(trans('auth.failed'))
        ->and($fifth['html'])->toContain('data-login-lock')->toMatch('/<button[^>]*type="submit"[^>]*\sdisabled[\s>]/');
});

it('blocks the browser that reaches the IP limit but reports it to every browser on that IP', function () {
    $user = User::factory()->create();
    $browser = lockBrowser();

    foreach (range(1, 20) as $i) {
        $result = lockLogin($this, $browser, "nadie{$i}@x.test", 'mala');
        expect($result['seconds'])->toBe($i === 20 ? 60 : 0);
    }

    expect(lockPage($this, lockBrowser())['seconds'])->toBe(60)
        ->and(lockLogin($this, $browser, $user->email, ip: '10.0.0.2')['ok'])->toBeFalse();
});

it('keeps the block after reloading the page and counts down', function () {
    $browser = lockBrowser();

    $clean = lockPage($this, $browser);
    expect($clean['seconds'])->toBe(0)->and($clean['html'])->not->toContain('data-login-lock');

    lockByEmail($this, $browser);
    $this->travel(25)->seconds();

    $page = lockPage($this, $browser);

    expect($page['seconds'])->toBe(35)
        ->and($page['html'])->toContain('data-login-lock')->toContain('Inicio de sesión bloqueado por demasiados intentos')
        ->toMatch('/<button[^>]*type="submit"[^>]*\sdisabled[\s>]/');
});

it('does not punish another browser behind the same IP', function () {
    $user = User::factory()->create();
    $blocked = lockBrowser();
    $other = lockBrowser();
    lockByEmail($this, $blocked);

    expect(lockPage($this, $other)['seconds'])->toBe(0);

    // El email bloqueado sigue bloqueado por email+IP, sin bloquear al resto del navegador.
    $sameEmail = lockLogin($this, $other, 'nadie@x.test', 'mala');
    expect($sameEmail['error'])->toBe(lockMessage(60))
        ->and($sameEmail['seconds'])->toBe(0)
        ->and(lockLogin($this, $other, $user->email)['ok'])->toBeTrue();
});

it('is not extended by attempts and lets the browser in exactly when it expires', function () {
    $user = User::factory()->create();
    $browser = lockBrowser();
    lockByEmail($this, $browser);

    $previous = 0;

    foreach ([10, 30, 59] as $elapsed) {
        $this->travel($elapsed - $previous)->seconds();
        $previous = $elapsed;

        expect(lockLogin($this, $browser, "otro{$elapsed}@x.test", 'mala')['error'])->toBe(lockMessage(60 - $elapsed));
    }

    $this->travel(1)->seconds();

    $result = lockLogin($this, $browser, $user->email);

    expect($result['ok'])->toBeTrue()->and($result['seconds'])->toBe(0);
});

it('blocks only for the time left of the email window', function () {
    $user = User::factory()->create();
    $browser = lockBrowser();

    foreach (range(1, 4) as $i) {
        lockLogin($this, $browser, 'nadie@x.test', 'mala');
    }

    $this->travel(45)->seconds();

    expect(lockLogin($this, $browser, 'nadie@x.test', 'mala')['seconds'])->toBe(15);

    $this->travel(15)->seconds();

    expect(lockLogin($this, $browser, $user->email)['ok'])->toBeTrue();
});

it('does not let the client change the remaining seconds', function () {
    Volt::test('pages.auth.login')->set('lockSeconds', 0);
})->throws(CannotUpdateLockedPropertyException::class);
