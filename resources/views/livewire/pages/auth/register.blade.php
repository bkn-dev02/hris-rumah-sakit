<?php

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\Security\Rules\RegistrationRules;
use Modules\Security\Services\RegistrationService;

use function Livewire\Volt\layout;
use function Livewire\Volt\protect;
use function Livewire\Volt\state;

layout('layouts.guest');

// Terkunci: tidak bisa diubah dari browser, hanya oleh server.
state([
    'show_preview' => false,
    'username_preview' => '',
])->locked();

state([
    'step' => 1,
    'email' => '',
    'phone' => '',
    'name' => '',
    'date_of_birth' => '',
    'password' => '',
    'password_confirmation' => '',
    'accepted_data' => false,
]);

// Pembatasan percobaan per IP.
$throttle = protect(function (string $action, int $max, int $decaySeconds = 60): void {
    $key = "register:{$action}:" . request()->ip();

    if (RateLimiter::tooManyAttempts($key, $max)) {
        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'throttle' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.",
        ]);
    }

    RateLimiter::hit($key, $decaySeconds);
});

$normalizeInput = protect(function (): void {
    $this->email = RegistrationRules::normalizeEmail($this->email);
    $this->phone = RegistrationRules::normalizePhone($this->phone);
    $this->name = RegistrationRules::normalizeName($this->name);
});

$validateRegistration = protect(function (bool $requireDataConfirmation = false): array {
    $this->normalizeInput();

    return $this->validate(
        RegistrationRules::rules($requireDataConfirmation),
        RegistrationRules::messages()
    );
});

// Tentukan langkah mana yang berisi error.
$resolveStep = protect(function (array $errors): int {
    $keys = array_keys($errors);

    if (array_intersect($keys, ['email', 'phone'])) {
        return 1;
    }

    if (array_intersect($keys, ['name', 'date_of_birth'])) {
        return 2;
    }

    if (array_intersect($keys, ['password', 'password_confirmation'])) {
        return 3;
    }

    return $this->step;
});

$continueToDetails = function () {
    $this->throttle('step1', 20);
    $this->normalizeInput();

    $rules = RegistrationRules::rules();
    $this->validate(
        ['email' => $rules['email'], 'phone' => $rules['phone']],
        RegistrationRules::messages()
    );

    $this->step = 2;
};

$continueToPassword = function () {
    $this->normalizeInput();

    $rules = RegistrationRules::rules();
    $this->validate(
        ['name' => $rules['name'], 'date_of_birth' => $rules['date_of_birth']],
        RegistrationRules::messages()
    );

    $this->step = 3;
};

$openPreview = function () {
    try {
        $this->throttle('preview', 10);
        $validated = $this->validateRegistration();
    } catch (ValidationException $exception) {
        $this->step = $this->resolveStep($exception->errors());
        $this->show_preview = false;

        throw $exception;
    }

    $this->username_preview = app(RegistrationService::class)
        ->previewUsername($validated['name'], $validated['date_of_birth']);
    $this->accepted_data = false;
    $this->show_preview = true;
};

$closePreview = function () {
    $this->show_preview = false;
    $this->accepted_data = false;
};

$register = function () {
    try {
        $this->throttle('register', 5);
        $validated = $this->validateRegistration(true);
        $user = app(RegistrationService::class)->register($validated);
    } catch (ValidationException $exception) {
        $errors = $exception->errors();

        // Modal tetap terbuka hanya jika satu-satunya masalah adalah centang persetujuan.
        if (array_keys($errors) !== ['accepted_data']) {
            $this->show_preview = false;
            $this->step = $this->resolveStep($errors);
        }

        throw $exception;
    }

    $this->reset('password', 'password_confirmation');

    return redirect()
        ->route('login')
        ->with('status', "Registrasi berhasil. Username Anda {$user->username}. Akun menunggu aktivasi HRD.");
};

?>

<div class="mx-auto w-full max-w-2xl rounded-xl border border-[#dfeee1] bg-white p-6 shadow-sm sm:p-8">
    <div class="mb-6">
        <h1 class="text-xl font-bold text-[#1f4d3d]">Registrasi Akun</h1>
        <p class="mt-1 text-sm text-slate-500">Akun baru perlu diaktifkan HRD sebelum dapat digunakan untuk login.</p>

        <div class="mt-5 grid grid-cols-3 gap-3 text-xs font-medium" role="group" aria-label="Progres registrasi">
            @foreach([1 => 'Email & HP', 2 => 'Data diri', 3 => 'Password'] as $number => $label)
            <div aria-current="{{ $step === $number ? 'step' : 'false' }}">
                <div class="h-1.5 overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full bg-[#1f4d3d] transition-all duration-300 {{ $step > $number ? 'w-full' : ($step === $number ? 'w-1/2' : 'w-0') }}"></div>
                </div>
                <p class="mt-2 text-center {{ $step >= $number ? 'text-[#1f4d3d]' : 'text-slate-400' }}">
                    {{ $number }}. {{ $label }}
                </p>
            </div>
            @endforeach
        </div>
    </div>

    @error('throttle')
    <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ $message }}</div>
    @enderror

    @if($step === 1)
    <section class="space-y-4">
        <div>
            <label for="email" class="mb-1 block text-sm font-medium text-[#1f4d3d]">Email</label>
            <input wire:model="email" id="email" type="email" autocomplete="email" required
                class="w-full rounded-lg border border-[#dfeee1] px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
            @error('email') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="phone" class="mb-1 block text-sm font-medium text-[#1f4d3d]">Nomor HP</label>
            <input wire:model="phone" id="phone" type="tel" inputmode="numeric" autocomplete="tel" maxlength="20" placeholder="08xxxxxxxxxx" required
                class="w-full rounded-lg border border-[#dfeee1] px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
            @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <button type="button" wire:click="continueToDetails" wire:loading.attr="disabled" wire:target="continueToDetails"
            class="w-full rounded-lg bg-[#1f4d3d] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#173f34] disabled:opacity-60">
            <span wire:loading.remove wire:target="continueToDetails">Selanjutnya</span>
            <span wire:loading wire:target="continueToDetails">Memeriksa...</span>
        </button>
    </section>
    @elseif($step === 2)
    <section class="space-y-4">
        <div>
            <label for="name" class="mb-1 block text-sm font-medium text-[#1f4d3d]">Nama Lengkap</label>
            <input wire:model="name" id="name" type="text" autocomplete="name" maxlength="150" required
                class="w-full rounded-lg border border-[#dfeee1] px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
            @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="date_of_birth" class="mb-1 block text-sm font-medium text-[#1f4d3d]">Tanggal Lahir</label>
            <input wire:model="date_of_birth" id="date_of_birth" type="date" min="1900-01-02" max="{{ now()->subDay()->toDateString() }}" required
                class="w-full rounded-lg border border-[#dfeee1] px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
            @error('date_of_birth') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="flex gap-3">
            <button type="button" wire:click="$set('step', 1)"
                class="w-1/3 rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600">
                Kembali
            </button>
            <button type="button" wire:click="continueToPassword"
                class="w-2/3 rounded-lg bg-[#1f4d3d] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#173f34]">
                Selanjutnya
            </button>
        </div>
    </section>
    @else
    <section class="space-y-4">
        <div>
            <label for="password" class="mb-1 block text-sm font-medium text-[#1f4d3d]">Password</label>
            <div x-data="{
                    visible: false,
                    strength: 0,
                    updateStrength(value) {
                        const characterTypes = [
                            /[a-z]/.test(value),
                            /[A-Z]/.test(value),
                            /[0-9]/.test(value),
                            /[^A-Za-z0-9]/.test(value),
                        ].filter(Boolean).length;

                        this.strength = value.length === 0 ? 0
                            : value.length < 8 || characterTypes < 2 ? 1
                            : value.length >= 12 && characterTypes >= 3 ? 3
                            : 2;
                    }
                }" x-init="updateStrength($refs.passwordInput.value)">
                <div class="relative">
                    <input wire:model="password" x-ref="passwordInput" x-on:input="updateStrength($event.target.value)"
                        x-bind:type="visible ? 'text' : 'password'" id="password" autocomplete="new-password" maxlength="72" required
                        class="w-full rounded-lg border border-[#dfeee1] px-3 py-2 pr-11 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                    <button type="button" x-on:click="visible = !visible"
                        x-bind:aria-label="visible ? 'Sembunyikan password' : 'Tampilkan password'"
                        class="absolute inset-y-0 right-3 flex items-center text-[#2a684f] transition hover:text-[#1f4d3d]">
                        <i class="fa-solid" x-bind:class="visible ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="mt-2" aria-live="polite">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-500">Kekuatan password</span>
                        <span x-text="['Belum diisi', 'Lemah', 'Cukup', 'Kuat'][strength]"
                            x-bind:class="strength < 2 ? 'text-red-600' : strength === 2 ? 'text-amber-600' : 'text-emerald-700'"></span>
                    </div>
                    <div class="mt-1 flex gap-1" aria-hidden="true">
                        <span class="h-1 flex-1 rounded-full" x-bind:class="strength >= 1 ? 'bg-red-500' : 'bg-slate-200'"></span>
                        <span class="h-1 flex-1 rounded-full" x-bind:class="strength >= 2 ? (strength === 2 ? 'bg-amber-500' : 'bg-emerald-500') : 'bg-slate-200'"></span>
                        <span class="h-1 flex-1 rounded-full" x-bind:class="strength >= 3 ? 'bg-emerald-500' : 'bg-slate-200'"></span>
                    </div>
                    <p class="mt-1 text-xs text-slate-500">Gunakan minimal 8 karakter dan kombinasikan huruf, angka, atau simbol.</p>
                </div>
            </div>
            @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="password_confirmation" class="mb-1 block text-sm font-medium text-[#1f4d3d]">Konfirmasi Password</label>
            <div x-data="{ visible: false }" class="relative">
                <input wire:model="password_confirmation" x-ref="passwordConfirmationInput"
                    x-bind:type="visible ? 'text' : 'password'" id="password_confirmation" autocomplete="new-password" maxlength="72" required
                    class="w-full rounded-lg border border-[#dfeee1] px-3 py-2 pr-11 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                <button type="button" x-on:click="visible = !visible"
                    x-bind:aria-label="visible ? 'Sembunyikan konfirmasi password' : 'Tampilkan konfirmasi password'"
                    class="absolute inset-y-0 right-3 flex items-center text-[#2a684f] transition hover:text-[#1f4d3d]">
                    <i class="fa-solid" x-bind:class="visible ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i>
                </button>
            </div>
            @error('password_confirmation') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="flex gap-3">
            <button type="button" wire:click="$set('step', 2)"
                class="w-1/3 rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600">
                Kembali
            </button>
            <button type="button" wire:click="openPreview" wire:loading.attr="disabled" wire:target="openPreview"
                class="w-2/3 rounded-lg bg-[#1f4d3d] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#173f34] disabled:opacity-60">
                <span wire:loading.remove wire:target="openPreview">Preview Data</span>
                <span wire:loading wire:target="openPreview" aria-live="polite">Memeriksa data...</span>
            </button>
        </div>
    </section>
    @endif

    <div class="mt-6 text-center text-sm text-slate-500">
        Sudah memiliki akun?
        <a href="{{ route('login') }}" class="font-semibold text-[#2a684f] hover:underline" wire:navigate>Masuk</a>
    </div>

    @if($show_preview)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
        x-data="{ init() { document.body.classList.add('overflow-hidden') }, destroy() { document.body.classList.remove('overflow-hidden') } }"
        x-on:keydown.escape.window="$wire.closePreview()">
        <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="registration-preview-title">
            <h2 id="registration-preview-title" class="text-lg font-bold text-[#1f4d3d]">Periksa Data Registrasi</h2>
            <p class="mt-1 text-sm text-slate-500">Pastikan informasi berikut sudah benar sebelum mendaftar.</p>

            <dl class="mt-5 space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Nama</dt>
                    <dd class="text-right font-medium text-slate-800">{{ $name }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Username (perkiraan)</dt>
                    <dd class="text-right font-medium text-slate-800">{{ $username_preview }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Email</dt>
                    <dd class="text-right font-medium text-slate-800">{{ $email }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Nomor HP</dt>
                    <dd class="text-right font-medium text-slate-800">{{ $phone }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-slate-500">Tanggal Lahir</dt>
                    <dd class="text-right font-medium text-slate-800">{{ $date_of_birth }}</dd>
                </div>
            </dl>
            <p class="mt-2 text-xs text-slate-400">Username final ditampilkan setelah registrasi berhasil.</p>

            <label class="mt-5 flex items-start gap-2 text-sm text-slate-700">
                <input wire:model.live="accepted_data" type="checkbox" class="mt-1 rounded border-slate-300 text-[#1f4d3d] focus:ring-[#2a684f]">
                <span>Saya menyatakan bahwa data yang diisi adalah benar.</span>
            </label>
            @error('accepted_data') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror

            <div class="mt-6 flex justify-end gap-3">
                <button type="button" wire:click="closePreview"
                    class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600">
                    Perbaiki Data
                </button>
                <button type="button" wire:click="register" wire:loading.attr="disabled" wire:target="register" @disabled(!$accepted_data)
                    class="rounded-lg bg-[#1f4d3d] px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">
                    <span wire:loading.remove wire:target="register">Register</span>
                    <span wire:loading wire:target="register">Memproses...</span>
                </button>
            </div>
        </div>
    </div>
    @endif
</div>