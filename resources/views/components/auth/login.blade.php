<?php

use Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

new class extends Component
{
    public $email = '';
    public $password = '';
    public $remember = false;

    protected $rules = [
        'email' => 'required|email',
        'password' => 'required|string',
    ];

    public function login()
    {
        $this->validate();

        if (Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            session()->regenerate();
            return redirect()->intended('/dashboard');
        }

        throw ValidationException::withMessages([
            'email' => __('auth.failed'),
        ]);
    }
};
?>

<main class="min-h-dvh bg-[#F5F3EE] flex flex-col justify-between px-6 py-10 sm:px-10">
    <header class="max-w-5xl w-full mx-auto flex items-center justify-between border-b border-[#DDD9D0] pb-4">
        <span class="font-mono text-xs tracking-[0.14em] uppercase text-[#344B40] font-medium">LockNode Intelligence</span>
        <span class="font-mono text-[11px] text-[#5D6058]">Acceso privado</span>
    </header>

    <section class="max-w-md w-full mx-auto my-auto py-12">
        <div class="mb-8">
            <h1 class="font-editorial text-4xl sm:text-5xl text-[#242622]">Iniciar sesión</h1>
            <p class="mt-2 text-sm text-[#5D6058]">Accede al catálogo de empresas, señales y expedientes comerciales.</p>
        </div>

        <div class="relative overflow-hidden bg-[#FDFCF9] border border-[#DDD9D0] rounded p-6 sm:p-8">
            <div wire:loading wire:target="login" class="absolute top-0 left-0 right-0 h-0.5 bg-[#E7ECE9] overflow-hidden">
                <div class="h-full bg-[#344B40] animate-loading-bar"></div>
            </div>

            <form wire:submit="login" class="space-y-5">
                <div>
                    <label for="email" class="block text-xs font-medium text-[#242622] mb-1.5">Correo electrónico</label>
                    <input id="email"
                           type="email"
                           wire:model="email"
                           required
                           autofocus
                           autocomplete="email"
                           placeholder="nombre@empresa.com"
                           class="mi-input w-full px-3.5 py-2.5 text-sm">
                    @error('email')
                        <p class="mt-1.5 text-xs text-[#8C2D28]">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-xs font-medium text-[#242622] mb-1.5">Contraseña</label>
                    <input id="password"
                           type="password"
                           wire:model="password"
                           required
                           autocomplete="current-password"
                           placeholder="••••••••"
                           class="mi-input w-full px-3.5 py-2.5 text-sm">
                    @error('password')
                        <p class="mt-1.5 text-xs text-[#8C2D28]">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex items-center justify-between pt-1">
                    <label for="remember" class="inline-flex items-center gap-2 text-xs text-[#5D6058] cursor-pointer">
                        <input id="remember"
                               type="checkbox"
                               wire:model="remember"
                               class="h-4 w-4 rounded-sm border-[#B8B3A7] text-[#344B40] focus:ring-[#344B40]">
                        <span>Mantener sesión iniciada</span>
                    </label>
                </div>

                <button type="submit"
                        wire:loading.attr="disabled"
                        wire:target="login"
                        class="mi-btn-primary w-full py-2.5 px-4 text-sm font-medium flex items-center justify-center gap-2 cursor-pointer disabled:opacity-60">
                    <span wire:loading.remove wire:target="login">Entrar al panel</span>
                    <span wire:loading wire:target="login">Verificando credenciales…</span>
                </button>
            </form>
        </div>
    </section>

    <footer class="max-w-5xl w-full mx-auto border-t border-[#DDD9D0] pt-4 flex items-center justify-between text-[11px] text-[#5D6058]">
        <span>LockNode · Inteligencia Comercial B2B</span>
        <span class="font-mono">MX</span>
    </footer>
</main>
