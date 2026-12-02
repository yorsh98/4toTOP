<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Volt;

/**
 * H8: además del límite de 5 por email+IP, 20 fallos por IP en 60 s bloquean la IP 60 s.
 *
 * Se usa /livewire/update real para poder fijar la IP de cada intento.
 */
beforeEach(function () {
    $this->freezeTime();
    app()->setLocale('es');
});

/** @return array{ok: bool, error: ?string} */
function h8Login($test, string $email, string $password = 'password', string $ip = '10.0.0.1'): array
{
    $snapshot = Volt::test('pages.auth.login')->snapshot;

    $response = $test
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->postJson('/livewire/update', ['components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => ['form.email' => $email, 'form.password' => $password],
            'calls' => [['path' => '', 'method' => 'login', 'params' => []]],
        ]]], ['X-Livewire' => 'true'])
        ->assertOk();

    $memo = json_decode($response->json('components.0.snapshot'), true)['memo'];
    $ok = Auth::check();

    if ($ok) {
        Auth::logout();
    }

    return ['ok' => $ok, 'error' => $memo['errors']['form.email'][0] ?? null];
}

/** Fallos con emails distintos, para no tocar el límite por email. */
function h8Fail($test, int $times, string $ip = '10.0.0.1'): void
{
    static $n = 0;

    foreach (range(1, $times) as $i) {
        $n++;
        expect(h8Login($test, "nadie{$n}@example.test", 'mala', $ip)['error'])->toBe(trans('auth.failed'));
    }
}

function h8Blocked(int $seconds): string
{
    return trans('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]);
}

it('keeps the limit of five failures per email and IP', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $i) {
        expect(h8Login($this, $user->email, 'mala')['error'])->toBe(trans('auth.failed'));
    }

    expect(h8Login($this, $user->email))->toBe(['ok' => false, 'error' => h8Blocked(60)]);

    $other = User::factory()->create();
    expect(h8Login($this, $other->email)['ok'])->toBeTrue();
});

it('allows twenty failures and then blocks the IP even with a correct password', function () {
    $user = User::factory()->create();

    h8Fail($this, 20);

    expect(h8Login($this, $user->email))->toBe(['ok' => false, 'error' => h8Blocked(60)]);
    expect(h8Login($this, 'otro@example.test', 'mala')['error'])->toBe(h8Blocked(60));
});

it('still logs in after nineteen failures', function () {
    $user = User::factory()->create();

    h8Fail($this, 19);

    expect(h8Login($this, $user->email))->toBe(['ok' => true, 'error' => null]);
});

it('does not count nor reset on successful logins', function () {
    $user = User::factory()->create();

    foreach (range(1, 25) as $i) {
        expect(h8Login($this, $user->email)['ok'])->toBeTrue();
    }

    h8Fail($this, 19);
    expect(h8Login($this, $user->email)['ok'])->toBeTrue();
    h8Fail($this, 1);

    expect(h8Login($this, $user->email)['ok'])->toBeFalse();
});

it('counts failures of pending, rejected and suspended accounts', function () {
    $accounts = [
        User::factory()->create(['approved_at' => null]),
        User::factory()->create(['rejected_at' => now()]),
        User::factory()->create(['suspended_at' => now()]),
        User::factory()->create(['approved_at' => null]),
    ];

    foreach ($accounts as $account) {
        foreach (range(1, 5) as $i) {
            expect(h8Login($this, $account->email)['ok'])->toBeFalse();
        }
    }

    expect(h8Login($this, User::factory()->create()->email))->toBe(['ok' => false, 'error' => h8Blocked(60)]);
});

it('blocks for sixty seconds counted from the moment the limit is reached', function () {
    $user = User::factory()->create();

    h8Fail($this, 19);
    $this->travel(50)->seconds();
    h8Fail($this, 1);

    $this->travel(20)->seconds();
    expect(h8Login($this, $user->email))->toBe(['ok' => false, 'error' => h8Blocked(40)]);

    $this->travel(41)->seconds();
    expect(h8Login($this, $user->email)['ok'])->toBeTrue();
});

it('does not extend the block with attempts made while blocked', function () {
    $user = User::factory()->create();

    h8Fail($this, 20);

    foreach (range(1, 5) as $i) {
        $this->travel(10)->seconds();
        expect(h8Login($this, "bloqueado{$i}@example.test", 'mala')['error'])->toBe(h8Blocked(60 - 10 * $i));
    }

    $this->travel(11)->seconds();
    expect(h8Login($this, $user->email)['ok'])->toBeTrue();
});

it('starts counting again once the window expires', function () {
    $user = User::factory()->create();

    h8Fail($this, 19);
    $this->travel(61)->seconds();
    h8Fail($this, 19);

    expect(h8Login($this, $user->email)['ok'])->toBeTrue();
});

it('does not affect another IP', function () {
    $user = User::factory()->create();

    h8Fail($this, 20, '10.0.0.1');

    expect(h8Login($this, $user->email, ip: '10.0.0.1')['ok'])->toBeFalse()
        ->and(h8Login($this, $user->email, ip: '10.0.0.2')['ok'])->toBeTrue();
});

it('says in both languages that the user is blocked for too many attempts', function (string $locale, string $blocked, string $attempts) {
    $message = trans('auth.throttle', ['seconds' => 37, 'minutes' => 1], $locale);

    expect(mb_strtolower($message))->toContain($blocked)->toContain($attempts)->toContain('37');
})->with([
    'es' => ['es', 'bloquead', 'demasiados intentos'],
    'en' => ['en', 'blocked', 'too many'],
]);
