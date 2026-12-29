@extends('layouts.base')

@section('title', 'Dashboard — Aruna Hospitality Cloud')
@section('body-class', 'app-body')

@section('content')
<div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Navigasi aplikasi">
        <a href="{{ route('landing') }}" class="sidebar-brand text-decoration-none">
            <img src="{{ asset('logo-mark.svg') }}" alt="Aruna">
            <span class="d-flex flex-column">
                <span class="word">ARUNA</span>
                <span class="sub">Hospitality Cloud</span>
            </span>
        </a>

        <div class="side-section">Operasional</div>
        <a class="side-link" href="#/" data-nav="dashboard"><i class="bi bi-grid-1x2-fill"></i> Dashboard</a>
        <a class="side-link" href="#/reservations" data-nav="reservations"><i class="bi bi-calendar2-check"></i> Reservasi</a>
        <a class="side-link" href="#/rooms" data-nav="rooms"><i class="bi bi-door-open"></i> Kamar</a>
        <a class="side-link" href="#/invoices" data-nav="invoices"><i class="bi bi-receipt"></i> Tagihan</a>
        <a class="side-link" href="#/payments" data-nav="payments"><i class="bi bi-credit-card-2-front"></i> Pembayaran</a>

        <div class="side-section" data-perm="management">Sistem &amp; Kontrol</div>
        <a class="side-link" href="#/reconciliation" data-nav="reconciliation" data-perm="management"><i class="bi bi-arrow-left-right"></i> Rekonsiliasi</a>
        <a class="side-link" href="#/integration" data-nav="integration" data-perm="integration"><i class="bi bi-diagram-3"></i> Integrasi</a>
        <a class="side-link" href="#/audit" data-nav="audit" data-perm="management"><i class="bi bi-journal-text"></i> Audit Log</a>
        <a class="side-link" href="#/team" data-nav="team"><i class="bi bi-people"></i> Tim &amp; Peran</a>

        <div class="side-section">Lainnya</div>
        <a class="side-link" href="{{ route('docs') }}" target="_blank" rel="noopener"><i class="bi bi-braces"></i> Dokumentasi API</a>
        <a class="side-link" href="{{ route('landing') }}"><i class="bi bi-house-door"></i> Halaman Utama</a>

        <div class="side-user">
            <div class="side-user-card">
                <div class="d-flex align-items-center gap-2">
                    <span class="avatar-circle" id="sideInitials">{{ $bootstrap['user']['initials'] }}</span>
                    <div class="overflow-hidden">
                        <div class="name text-truncate" id="sideUserName">{{ $bootstrap['user']['name'] }}</div>
                        <div class="role text-truncate" id="sideUserRole">{{ $bootstrap['user']['role_label'] }}</div>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}" class="d-grid">
                    @csrf
                    <button type="submit" class="btn-logout"><i class="bi bi-box-arrow-left me-1"></i> Keluar</button>
                </form>
            </div>
        </div>
    </aside>

    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

    <div class="app-main">
        <header class="topbar">
            <button class="btn btn-paper btn-icon menu-toggle" id="menuToggle" type="button" aria-label="Buka menu">
                <i class="bi bi-list"></i>
            </button>
            <div>
                <div class="topbar-crumb" id="topbarCrumb">Aruna · Workspace</div>
                <div class="topbar-title" id="topbarTitle">Dashboard</div>
            </div>
            <div class="topbar-actions">
                <span class="topbar-clock" id="topbarClock"></span>
                <span class="chip chip-lime d-none d-md-inline-flex" id="roleChip">{{ $bootstrap['user']['role_label'] }}</span>
                <a href="{{ route('docs') }}" target="_blank" rel="noopener" class="btn btn-paper btn-sm d-none d-sm-inline-flex"><i class="bi bi-braces"></i> API Docs</a>
            </div>
        </header>

        <main class="app-content" id="appView" aria-live="polite">
            <div class="page-head">
                <div>
                    <h1>Memuat dashboard…</h1>
                    <p>Menyiapkan data dari server.</p>
                </div>
            </div>
            <div class="kpi-grid">
                @for ($i = 0; $i < 4; $i++)
                    <div class="kpi-card"><div class="skeleton" style="height:78px;"></div></div>
                @endfor
            </div>
            <div class="panel"><div class="skeleton" style="height:220px;"></div></div>
        </main>
    </div>
</div>

<div class="app-toast-wrap" id="toastWrap" aria-live="polite" aria-atomic="true"></div>
<div id="modalRoot"></div>

<script id="bootstrap-data" type="application/json">{!! json_encode($bootstrap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@push('scripts')
<script src="{{ asset('js/dashboard.js') }}" defer></script>
@endpush
