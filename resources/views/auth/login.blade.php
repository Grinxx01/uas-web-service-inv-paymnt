@extends('layouts.base')

@section('title', 'Masuk — Aruna Hospitality Cloud')

@section('content')
<div class="login-shell">
    <aside class="login-brand">
        <div>
            <a href="{{ route('landing') }}" class="d-inline-flex align-items-center gap-2 text-decoration-none mb-4 mb-lg-5">
                <img src="{{ asset('logo-mark.svg') }}" width="42" height="42" alt="Aruna">
                <span class="d-flex flex-column lh-1">
                    <span class="font-display fw-bold" style="color:var(--paper);letter-spacing:.08em;">ARUNA</span>
                    <span style="font-size:.6rem;letter-spacing:.16em;color:rgba(245,240,230,.55);font-weight:700;">HOSPITALITY CLOUD</span>
                </span>
            </a>
            <div class="eyebrow" style="color:var(--lime);">Masuk ke ruang kerja</div>
            <h1 class="mt-3">Reservasi rapi,<br><span class="hl">pembayaran</span><br>terkendali.</h1>
            <p class="lead mt-3">Kelola kamar, reservasi, tagihan, pembayaran, integrasi, hingga rekonsiliasi dalam satu dashboard yang terhubung ke RESTful API yang sama.</p>
            <div class="login-points">
                <span><i class="bi bi-check-circle-fill"></i> Sesi aman + token API Sanctum</span>
                <span><i class="bi bi-check-circle-fill"></i> Hak akses berbeda untuk 5 peran</span>
                <span><i class="bi bi-check-circle-fill"></i> Simulasi gateway &amp; callback untuk demo</span>
            </div>
        </div>
        <img src="{{ asset('img/hero.svg') }}" alt="" class="login-art" aria-hidden="true">
        <div class="small" style="color:rgba(245,240,230,.45);">&copy; {{ date('Y') }} Aruna Hospitality Cloud · UAS Web Service</div>
    </aside>

    <main class="login-main">
        <div class="login-card fade-in">
            <div class="d-flex d-lg-none align-items-center gap-2 mb-3">
                <img src="{{ asset('logo-mark.svg') }}" width="38" height="38" alt="Aruna">
                <span class="font-display fw-bold" style="letter-spacing:.08em;">ARUNA</span>
            </div>
            <div class="surface">
                <div class="eyebrow">Selamat datang kembali</div>
                <h2 class="mt-2 mb-1" style="font-size:1.75rem;">Masuk ke akun Anda</h2>
                <p class="text-muted-ink small mb-4">Gunakan email dan kata sandi akun hotel. Belum punya akun tamu? Daftar lewat <code>POST /api/v1/auth/register</code>.</p>

                @if (session('status'))
                    <div class="callout lime mb-3"><i class="bi bi-info-circle-fill me-1"></i> {{ session('status') }}</div>
                @endif

                @if ($errors->any())
                    <div class="callout mb-3" style="background:#ffe0d8;">
                        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i> Gagal masuk</div>
                        <ul class="mb-0 ps-3 small">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('login.attempt') }}" id="loginForm" novalidate>
                    @csrf
                    <input type="hidden" name="next" id="nextField" value="{{ old('next', request('next')) }}">

                    <div class="mb-3">
                        <label for="email" class="form-label">Alamat email</label>
                        <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email', request('email')) }}" placeholder="nama@aruna.test" required autofocus autocomplete="username">
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Kata sandi</label>
                        <div class="input-group">
                            <input type="password" class="form-control border-end-0 @error('password') is-invalid @enderror" id="password" name="password" placeholder="••••••••" required autocomplete="current-password" style="border-top-right-radius:0;border-bottom-right-radius:0;">
                            <button class="btn btn-paper" type="button" id="togglePassword" aria-label="Tampilkan kata sandi" style="border-top-left-radius:0;border-bottom-left-radius:0;box-shadow:none;border-left:0;">
                                <i class="bi bi-eye" id="togglePasswordIcon"></i>
                            </button>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="remember" id="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="remember">Ingat saya di perangkat ini</label>
                        </div>
                        <span class="chip chip-paper"><i class="bi bi-shield-lock"></i> CSRF aktif</span>
                    </div>

                    <button type="submit" class="btn btn-ink btn-lg w-100" id="loginSubmit">
                        <i class="bi bi-box-arrow-in-right"></i> Masuk ke Dashboard
                    </button>
                </form>

                <hr class="my-4" style="border-color:var(--ink);opacity:.2;">

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="form-label mb-0">Akun demo (klik untuk mengisi)</span>
                    <span class="chip chip-lime">sandi: password</span>
                </div>
                <div class="row g-2">
                    @php
                        $demoUsers = [
                            ['name' => 'Afdhal (Tamu)', 'email' => 'afdhal@aruna.test'],
                            ['name' => 'Risma (Tamu)', 'email' => 'risma@aruna.test'],
                            ['name' => 'Viola (Front Desk)', 'email' => 'viola@aruna.test'],
                            ['name' => 'Nurul (Admin Reservasi)', 'email' => 'nurul@aruna.test'],
                            ['name' => 'Budi (Admin Pembayaran)', 'email' => 'budi@aruna.test'],
                            ['name' => 'Manajemen Hotel', 'email' => 'manajemen@aruna.test'],
                        ];
                    @endphp
                    @foreach ($demoUsers as $demo)
                        <div class="col-sm-6">
                            <button type="button" class="demo-account-pill demo-fill" data-email="{{ $demo['email'] }}">
                                <span class="d-flex align-items-center gap-2">
                                    <span class="avatar">{{ strtoupper(substr($demo['name'], 0, 1)) }}</span>
                                    <span class="small fw-bold">{{ $demo['name'] }}</span>
                                </span>
                                <i class="bi bi-arrow-right-circle-fill"></i>
                            </button>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="text-center mt-3">
                <a href="{{ route('landing') }}" class="btn btn-ghost btn-sm"><i class="bi bi-arrow-left"></i> Kembali ke halaman utama</a>
                <a href="{{ route('docs') }}" class="btn btn-ghost btn-sm"><i class="bi bi-braces"></i> Dokumentasi API</a>
            </div>
        </div>
    </main>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/login.js') }}" defer></script>
@endpush
