<?php

use Modules\Security\Rules\RegistrationRules;
use Modules\Security\Services\RegistrationService;

use function Livewire\Volt\layout;
use function Livewire\Volt\state;

layout('layouts.guest');

state([
    'step' => 1,
    'email' => '',
    'phone' => '',
    'name' => '',
    'date_of_birth' => '',
    'password' => '',
    'password_confirmation' => '',
    'accepted_data' => false,
    'show_preview' => false,
    'username_preview' => '',
]);

$continueToDetails = function () {
    $this->validate([
        'email' => RegistrationRules::rules()['email'],
        'phone' => RegistrationRules::rules()['phone'],
    ]);

    $this->step = 2;
};

$continueToPassword = function () {
    $this->validate([
        'name' => RegistrationRules::rules()['name'],
        'date_of_birth' => RegistrationRules::rules()['date_of_birth'],
    ]);

    $this->step = 3;
};

$openPreview = function () {
    $validated = $this->validate(RegistrationRules::rules());
    $this->username_preview = app(RegistrationService::class)
        ->previewUsername($validated['name'], $validated['date_of_birth']);
    $this->show_preview = true;
};

$register = function () {
    $validated = $this->validate(RegistrationRules::rules(requireDataConfirmation: true));
    $user = app(RegistrationService::class)->register($validated);

    return redirect()
        ->route('login')
        ->with('status', "Registrasi berhasil. Username Anda {$user->username}. Akun menunggu aktivasi HRD.");
};

?>

<div class="mx-auto w-full max-w-2xl rounded-xl border border-[#dfeee1] bg-white p-6 shadow-sm sm:p-8">
    <div class="mb-6">
        <h1 class="text-xl font-bold text-[#1f4d3d]">Registrasi Akun</h1>
        <p class="mt-1 text-sm text-slate-500">Akun baru perlu diaktifkan HRD sebelum dapat digunakan untuk login.</p>

        <div class="mt-5 grid grid-cols-3 gap-2 text-xs font-medium">
            @foreach([1 => 'Email & HP', 2 => 'Data diri', 3 => 'Password'] as $number => $label)
                <div class="rounded-lg px-3 py-2 text-center {{ $step >= $number ? 'bg-[#1f4d3d] text-white' : 'bg-slate-100 text-slate-500' }}">
                    {{ $number }}. {{ $label }}
                </div>
            @endforeach
        </div>
    </div>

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
                <input wire:model="phone" id="phone" type="tel" autocomplete="tel" maxlength="20" required
                    class="w-full rounded-lg border border-[#dfeee1] px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                @error('phone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <button type="button" wire:click="continueToDetails"
                class="w-full rounded-lg bg-[#1f4d3d] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#173f34]">
                Selanjutnya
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
                <input wire:model="date_of_birth" id="date_of_birth" type="date" max="{{ now()->subDay()->toDateString() }}" required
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
                <input wire:model="password" id="password" type="password" autocomplete="new-password" required
                    class="w-full rounded-lg border border-[#dfeee1] px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                @error('password') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="password_confirmation" class="mb-1 block text-sm font-medium text-[#1f4d3d]">Konfirmasi Password</label>
                <input wire:model="password_confirmation" id="password_confirmation" type="password" autocomplete="new-password" required
                    class="w-full rounded-lg border border-[#dfeee1] px-3 py-2 text-sm focus:border-[#2a684f] focus:outline-none focus:ring-1 focus:ring-[#dfeee1]">
                @error('password_confirmation') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="flex gap-3">
                <button type="button" wire:click="$set('step', 2)"
                    class="w-1/3 rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600">
                    Kembali
                </button>
                <button type="button" wire:click="openPreview"
                    class="w-2/3 rounded-lg bg-[#1f4d3d] px-4 py-2.5 text-sm font-semibold text-white hover:bg-[#173f34]">
                    Preview Data
                </button>
            </div>
        </section>
    @endif

    <div class="mt-6 text-center text-sm text-slate-500">
        Sudah memiliki akun?
        <a href="{{ route('login') }}" class="font-semibold text-[#2a684f] hover:underline" wire:navigate>Masuk</a>
    </div>

    @if($show_preview)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="registration-preview-title">
                <h2 id="registration-preview-title" class="text-lg font-bold text-[#1f4d3d]">Periksa Data Registrasi</h2>
                <p class="mt-1 text-sm text-slate-500">Pastikan informasi berikut sudah benar sebelum mendaftar.</p>

                <dl class="mt-5 space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Nama</dt><dd class="text-right font-medium text-slate-800">{{ $name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Username</dt><dd class="text-right font-medium text-slate-800">{{ $username_preview }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Email</dt><dd class="text-right font-medium text-slate-800">{{ $email }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Nomor HP</dt><dd class="text-right font-medium text-slate-800">{{ $phone }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Tanggal Lahir</dt><dd class="text-right font-medium text-slate-800">{{ $date_of_birth }}</dd></div>
                </dl>

                <label class="mt-5 flex items-start gap-2 text-sm text-slate-700">
                    <input wire:model="accepted_data" type="checkbox" class="mt-1 rounded border-slate-300 text-[#1f4d3d] focus:ring-[#2a684f]">
                    <span>Saya menyatakan bahwa data yang diisi adalah benar.</span>
                </label>
                @error('accepted_data') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror

                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" wire:click="$set('show_preview', false)"
                        class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600">
                        Perbaiki Data
                    </button>
                    <button type="button" wire:click="register" @disabled(!$accepted_data)
                        class="rounded-lg bg-[#1f4d3d] px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50">
                        Register
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
