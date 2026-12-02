<?php

namespace App\Livewire\Forms;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Validate;
use Livewire\Form;

class LoginForm extends Form
{
    #[Validate('required|string|email|max:255')]
    public string $email = '';

    #[Validate('required|string|max:1024')]
    public string $password = '';

    #[Validate('boolean')]
    public bool $remember = false;

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only(['email', 'password']), $this->remember)) {
            $this->recordFailedAttempt();

            throw ValidationException::withMessages([
                'form.email' => trans('auth.failed'),
            ]);
        }

        $user = Auth::user();
        if ($user?->isRejected()) {
            Auth::logout();
            $this->recordFailedAttempt();

            throw ValidationException::withMessages([
                'form.email' => 'Tu cuenta fue rechazada por un administrador.',
            ]);
        }

        if (! $user?->isApproved()) {
            Auth::logout();
            $this->recordFailedAttempt();

            throw ValidationException::withMessages([
                'form.email' => 'Tu cuenta está pendiente de aprobación por un administrador.',
            ]);
        }

        if ($user?->isSuspended()) {
            Auth::logout();
            $this->recordFailedAttempt();

            throw ValidationException::withMessages([
                'form.email' => 'Tu cuenta se encuentra suspendida. Contacta al administrador.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        $emailKey = $this->throttleKey();
        $ipBlockKey = $this->ipThrottleKey().':blocked';
        $seconds = max(
            RateLimiter::tooManyAttempts($emailKey, 5) ? RateLimiter::availableIn($emailKey) : 0,
            RateLimiter::availableIn($ipBlockKey),
        );

        if ($seconds <= 0) {
            return;
        }

        event(new Lockout(request()));

        throw ValidationException::withMessages([
            'form.email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    private function recordFailedAttempt(): void
    {
        RateLimiter::hit($this->throttleKey());

        $ipKey = $this->ipThrottleKey();

        if (RateLimiter::hit($ipKey, 60) === 20) {
            RateLimiter::hit($ipKey.':blocked', 60);
        }
    }

    private function ipThrottleKey(): string
    {
        return 'login:ip:'.request()->ip();
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->email).'|'.request()->ip());
    }
}
