<?php
use App\Livewire\Forms\LoginForm;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public LoginForm $form;

    #[Locked]
    public int $lockSeconds = 0;

    public function mount(): void
    {
        $this->lockSeconds = $this->form->lockoutSeconds();
    }

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        try {
            $this->validate();
            $this->form->authenticate();
        } finally {
            $this->form->password = '';
            $this->lockSeconds = $this->form->lockoutSeconds();
        }
        Session::regenerate();
        $this->redirectIntended(default: route('dashboard', absolute: false), navigate: true);
    }
};
?>

<div class="fo-auth-content">
    @if (session('status'))
        <div class="fo-alert fo-auth-status" role="status">{{ session('status') }}</div>
    @endif
    <form class="fo-auth-form" wire:submit="login" x-data="{
        left: 0,
        timer: null,
        countdown(seconds) {
            clearInterval(this.timer);
            const end = Date.now() + seconds * 1000;
            const tick = () => {
                this.left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
                if (! this.left) clearInterval(this.timer);
            };
            tick();
            if (this.left) this.timer = setInterval(tick, 250);
        },
        init() {
            this.countdown(this.$wire.lockSeconds);
            this.$wire.$watch('lockSeconds', (seconds) => this.countdown(seconds));
        },
        destroy() {
            clearInterval(this.timer);
        },
    }">
        @if ($lockSeconds > 0)
            <p class="fo-alert" role="status" data-login-lock x-show="left > 0">
                <span>Inicio de sesión bloqueado por demasiados intentos. <span aria-live="off">Podrás reintentar en <span x-text="left">{{ $lockSeconds }}</span> segundos.</span></span>
            </p>
        @endif
        <div>
            <label class="fo-label" for="email">{{ __('auth.email') }}</label>
            <input class="fo-input" wire:model="form.email" id="email" type="email" name="email" required autofocus autocomplete="username" aria-invalid="{{ $errors->has('form.email') ? 'true' : 'false' }}" @error('form.email') aria-describedby="email-error" @enderror>
            @error('form.email') <p class="fo-hint fo-hint--warn" id="email-error">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="fo-label" for="password">{{ __('auth.password') }}</label>
            <input class="fo-input" wire:model="form.password" id="password" type="password" name="password" required autocomplete="current-password" aria-invalid="{{ $errors->has('form.password') ? 'true' : 'false' }}" @error('form.password') aria-describedby="password-error" @enderror>
            @error('form.password') <p class="fo-hint fo-hint--warn" id="password-error">{{ $message }}</p> @enderror
        </div>
        <label class="fo-auth-remember" for="remember">
            <input wire:model="form.remember" id="remember" type="checkbox" name="remember">
            <span>{{ __('auth.remember_me') }}</span>
        </label>
        @if (Route::has('password.request'))
            <a class="fo-auth-link" href="{{ route('password.request') }}" wire:navigate>{{ __('auth.forgot_password') }}</a>
        @endif
        <button class="fo-btn fo-btn--primary" type="submit" @disabled($lockSeconds > 0) x-bind:disabled="left > 0">{{ __('auth.login') }}</button>
        @if (Route::has('register'))
            <p>¿No tienes cuenta? <a class="fo-auth-link" href="{{ route('register') }}" wire:navigate>Crear una cuenta</a></p>
        @endif
    </form>
</div>
