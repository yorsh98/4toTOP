<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Volt;

/**
 * H2: la contraseña del login no debe volver al navegador en el estado del componente.
 */
const H2_PASSWORD = 'Clave-Secreta-H2-9f3a';

function h2Attempt(string $email, string $password)
{
    return Volt::test('pages.auth.login')
        ->set('form.email', $email)
        ->set('form.password', $password)
        ->call('login');
}

/** Ni el estado ni el snapshot serializado contienen la contraseña. */
function h2AssertPasswordGone($component, string $password): void
{
    $component->assertSet('form.password', '');

    expect(json_encode($component->snapshot))->not->toContain($password);
}

it('clears the password after a successful login', function () {
    $user = User::factory()->create(['password' => H2_PASSWORD]);

    $component = h2Attempt($user->email, H2_PASSWORD);

    $component->assertHasNoErrors()->assertRedirect(route('dashboard', absolute: false));
    $this->assertAuthenticatedAs($user);
    h2AssertPasswordGone($component, H2_PASSWORD);
});

it('clears the password after wrong credentials and keeps the message and email', function () {
    $user = User::factory()->create();

    $component = h2Attempt($user->email, H2_PASSWORD);

    $component->assertHasErrors(['form.email'])->assertSee(trans('auth.failed'))->assertSet('form.email', $user->email);
    $this->assertGuest();
    h2AssertPasswordGone($component, H2_PASSWORD);
});

it('clears the password when the account cannot log in', function (array $attributes, string $message) {
    $user = User::factory()->create($attributes + ['password' => H2_PASSWORD]);

    $component = h2Attempt($user->email, H2_PASSWORD);

    $component->assertHasErrors(['form.email'])->assertSee($message)->assertNoRedirect();
    $this->assertGuest();
    h2AssertPasswordGone($component, H2_PASSWORD);
})->with([
    'pendiente' => [['approved_at' => null], 'pendiente de aprobación'],
    'rechazada' => [fn () => ['rejected_at' => now()], 'fue rechazada'],
    'suspendida' => [fn () => ['suspended_at' => now()], 'se encuentra suspendida'],
]);

it('clears the password when the attempt is locked out', function () {
    $user = User::factory()->create(['password' => H2_PASSWORD]);

    foreach (range(1, 5) as $i) {
        h2Attempt($user->email, 'mala-'.$i);
    }

    $component = h2Attempt($user->email, H2_PASSWORD);

    $component->assertHasErrors(['form.email']);
    $this->assertGuest();
    h2AssertPasswordGone($component, H2_PASSWORD);
});

it('clears the password when form validation fails', function () {
    $component = h2Attempt('no-es-un-correo', H2_PASSWORD);

    $component->assertHasErrors(['form.email']);
    h2AssertPasswordGone($component, H2_PASSWORD);
});

it('still allows retrying on the same component after a failure', function () {
    $user = User::factory()->create(['password' => H2_PASSWORD]);

    $component = h2Attempt($user->email, 'incorrecta')
        ->set('form.password', H2_PASSWORD)
        ->call('login');

    $component->assertHasNoErrors()->assertRedirect(route('dashboard', absolute: false));
    expect(Auth::id())->toBe($user->id);
});
