@extends('layouts.base')

@section('title', 'Aruna Hospitality Cloud — Reservasi Hotel & Pembayaran Terintegrasi')

@section('content')
<nav class="navbar navbar-expand-lg site-nav" id="siteNav">
    <div class="container py-2">
        <a class="navbar-brand d-flex align-items-center gap-2" href="{{ route('landing') }}">
            <img src="{{ asset('logo-mark.svg') }}" width="40" height="40" alt="Aruna">
            <span class="d-flex flex-column lh-1">
                <span class="font-display fw-bold" style="font-size:1.15rem;letter-spacing:.08em;">ARUNA</span>
                <span style="font-size:.6rem;letter-spacing:.16em;font-weight:700;color:#5b6470;">HOSPITALITY CLOUD</span>
            </span>
        </a>
        <button class="navbar-toggler border-2 border-dark rounded-3" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu" aria-controls="navMenu" aria-expanded="false" aria-label="Buka navigasi">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav mx-auto my-3 my-lg-0 gap-1">
                <li class="nav-item"><a class="nav-link" href="#kamar">Kamar</a></li>
                <li class="nav-item"><a class="nav-link" href="#alur">Alur Integrasi</a></li>
                <li class="nav-item"><a class="nav-link" href="#peran">Peran &amp; Akses</a></li>
                <li class="nav-item"><a class="nav-link" href="#keamanan">Keamanan</a></li>
                <li class="nav-item"><a class="nav-link" href="#akun-demo">Akun Demo</a></li>
            </ul>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('docs') }}" class="btn btn-paper btn-sm"><i class="bi bi-filetype-yml"></i> Dokumentasi API</a>
                @auth
                    <a href="{{ route('app') }}" class="btn btn-ink btn-sm"><i class="bi bi-grid-1x2-fill"></i> Buka Dashboard</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-lime btn-sm"><i class="bi bi-box-arrow-in-right"></i> Masuk</a>
                @endauth
            </div>
        </div>
    </div>
</nav>

<header class="hero">
    <div class="container">
        <div class="row align-items-center g-4 g-lg-5">
            <div class="col-lg-6">
                <div class="eyebrow hero-eyebrow">UAS Web Service · Integrasi Sistem Reservasi &amp; Pembayaran</div>
                <h1 class="hero-title">
                    Reservasi kamar.<br>
                    <span class="hl">Pembayaran</span><br>
                    <span class="hl-coral">terverifikasi.</span>
                </h1>
                <p class="hero-lead">
                    Aruna menjembatani <strong>Sistem Reservasi Hotel</strong> dan <strong>Sistem Pembayaran</strong> lewat RESTful API yang rapi: nominal dihitung server, callback gateway ditandatangani HMAC, setiap transaksi idempoten, dan status selalu bisa direkonsiliasi.
                </p>
                <div class="hero-actions">
                    <a href="#kamar" class="btn btn-ink btn-lg"><i class="bi bi-door-open-fill"></i> Jelajahi Kamar</a>
                    @auth
                        <a href="{{ route('app') }}" class="btn btn-lime btn-lg"><i class="bi bi-speedometer2"></i> Masuk Dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-lime btn-lg"><i class="bi bi-box-arrow-in-right"></i> Coba Demo</a>
                    @endauth
                    <a href="{{ route('docs') }}" class="btn btn-paper btn-lg"><i class="bi bi-code-slash"></i> OpenAPI 3.1</a>
                </div>
                <div class="row g-2 g-sm-3">
                    <div class="col-6 col-sm-3">
                        <div class="stat-tile">
                            <div class="num" data-count="{{ $stats['rooms'] }}">{{ $stats['rooms'] }}</div>
                            <div class="lbl">Total Kamar</div>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="stat-tile">
                            <div class="num" data-count="{{ $stats['available'] }}">{{ $stats['available'] }}</div>
                            <div class="lbl">Siap Dipesan</div>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="stat-tile">
                            <div class="num" data-count="{{ $stats['reservations'] }}">{{ $stats['reservations'] }}</div>
                            <div class="lbl">Reservasi Demo</div>
                        </div>
                    </div>
                    <div class="col-6 col-sm-3">
                        <div class="stat-tile">
                            <div class="num" data-count="{{ $stats['paid_invoices'] }}">{{ $stats['paid_invoices'] }}</div>
                            <div class="lbl">Tagihan Lunas</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="hero-visual">
                    <span class="hero-sticker-2"><i class="bi bi-shield-check"></i> HMAC-SHA256</span>
                    <img src="{{ asset('img/hero.svg') }}" alt="Ilustrasi integrasi reservasi dan pembayaran Aruna" width="620" height="520">
                    <span class="hero-sticker"><i class="bi bi-lightning-charge-fill"></i> Idempoten &amp; aman</span>
                </div>
            </div>
        </div>
    </div>
</header>

<div class="ticker" aria-hidden="true">
    <div class="ticker-track">
        @foreach (['POST /api/v1/invoices', 'PUT /api/v1/payments/{payment}/status', 'POST /api/v1/reservations/{reservation}/payment-notifications', 'Locking baris + Idempotency-Key', 'Rekonsiliasi otomatis', 'Audit trail lengkap'] as $item)
            <span class="ticker-item">{{ $item }}</span>
        @endforeach
        @foreach (['POST /api/v1/invoices', 'PUT /api/v1/payments/{payment}/status', 'POST /api/v1/reservations/{reservation}/payment-notifications', 'Locking baris + Idempotency-Key', 'Rekonsiliasi otomatis', 'Audit trail lengkap'] as $item)
            <span class="ticker-item">{{ $item }}</span>
        @endforeach
    </div>
</div>

<section class="section" id="kamar">
    <div class="container">
        <div class="section-head">
            <div class="eyebrow">Kamar &amp; Tarif</div>
            <h2 class="section-title">Pilih kamar, <span class="hl-simple">harga transparan.</span></h2>
            <p class="section-sub">Setiap tarif disimpan di server dan dihitung ulang saat reservasi dibuat. Total di layar selalu sama dengan yang divalidasi API.</p>
        </div>
        <div class="row g-4">
            @foreach ($rooms as $room)
                <div class="col-md-6 col-xl-3 reveal">
                    <article class="room-card">
                        <div class="room-media">
                            <img src="{{ $room->imageUrl() }}" alt="Kamar {{ $room->name }}" loading="lazy">
                            <span class="chip chip-ink">{{ $room->type->label() }}</span>
                            <span class="status-badge tone-{{ $room->status->tone() }} room-status">{{ $room->status->label() }}</span>
                        </div>
                        <div class="room-body">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <h3 class="room-name">{{ $room->name }}</h3>
                                <span class="chip chip-paper">No. {{ $room->number }}</span>
                            </div>
                            <p class="text-muted-ink small mb-2" style="min-height:3.9em;">{{ $room->description }}</p>
                            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                <span class="chip chip-paper"><i class="bi bi-people-fill"></i> {{ $room->capacity }} tamu</span>
                                <span class="chip chip-paper"><i class="bi bi-layers"></i> Lantai {{ $room->floor }}</span>
                            </div>
                            <div class="amenity-list">
                                @foreach (array_slice($room->amenities ?? [], 0, 4) as $amenity)
                                    <span class="chip">{{ $amenity }}</span>
                                @endforeach
                            </div>
                            <div class="d-flex align-items-end justify-content-between gap-2 mt-auto">
                                <div class="room-price">Rp {{ number_format($room->rate_per_night, 0, ',', '.') }} <small>/ malam</small></div>
                                @auth
                                    <a href="{{ route('app') }}#/reservations?new=1&amp;room={{ $room->id }}" class="btn btn-ink btn-sm"><i class="bi bi-calendar2-plus"></i> Pesan</a>
                                @else
                                    <a href="{{ route('login', ['next' => '/app#/reservations?new=1&room='.$room->id]) }}" class="btn btn-ink btn-sm"><i class="bi bi-calendar2-plus"></i> Pesan</a>
                                @endauth
                            </div>
                        </div>
                    </article>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="section pt-0" id="alur">
    <div class="container">
        <div class="section-head">
            <div class="eyebrow">Alur Integrasi</div>
            <h2 class="section-title">Dua sistem, satu kebenaran.</h2>
            <p class="section-sub">Sistem Reservasi (Sistem A) dan Sistem Pembayaran (Sistem B) berkomunikasi lewat kontrak REST yang eksplisit. Setiap perpindahan status tercatat dan dapat diaudit.</p>
        </div>
        <div class="row g-4">
            <div class="col-md-6 col-xl-3 reveal">
                <div class="step-card" style="--step-color: var(--lime);">
                    <div class="step-num">01 <span class="tag">Sistem Reservasi</span></div>
                    <h3>Buat reservasi</h3>
                    <p>Server memeriksa ketersediaan kamar, menghitung <code>malam × tarif</code>, dan menyimpan status <strong>PENDING</strong> dengan versi data.</p>
                    <code class="endpoint-line"><span class="method">POST</span> /api/v1/reservations</code>
                </div>
            </div>
            <div class="col-md-6 col-xl-3 reveal">
                <div class="step-card" style="--step-color: var(--blue);">
                    <div class="step-num">02 <span class="tag">Reservasi → Pembayaran</span></div>
                    <h3>Terbitkan tagihan</h3>
                    <p>Sistem Reservasi meminta tagihan dengan API key. Nominal diverifikasi ulang; satu reservasi hanya boleh punya satu tagihan aktif.</p>
                    <code class="endpoint-line"><span class="method">POST</span> /api/v1/invoices</code>
                </div>
            </div>
            <div class="col-md-6 col-xl-3 reveal">
                <div class="step-card" style="--step-color: var(--gold);">
                    <div class="step-num">03 <span class="tag">Gateway → Pembayaran</span></div>
                    <h3>Callback terverifikasi</h3>
                    <p>Gateway mengirim status dengan tanda tangan HMAC-SHA256 dan timestamp. Nominal, event id, dan status transisi diperiksa ketat.</p>
                    <code class="endpoint-line"><span class="method">PUT</span> /api/v1/payments/{payment}/status</code>
                </div>
            </div>
            <div class="col-md-6 col-xl-3 reveal">
                <div class="step-card" style="--step-color: var(--coral);">
                    <div class="step-num">04 <span class="tag">Pembayaran → Reservasi</span></div>
                    <h3>Konfirmasi otomatis</h3>
                    <p>Setelah tagihan lunas, Sistem Pembayaran mengirim notifikasi bertanda tangan ke Sistem Reservasi untuk mengubah status menjadi <strong>CONFIRMED</strong>.</p>
                    <code class="endpoint-line"><span class="method">POST</span> /api/v1/reservations/{code}/payment-notifications</code>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section pt-0" id="peran">
    <div class="container">
        <div class="section-head">
            <div class="eyebrow">Peran &amp; Kepemilikan Endpoint</div>
            <h2 class="section-title">Setiap orang punya <span class="hl-simple">batas aksesnya.</span></h2>
            <p class="section-sub">Kontrol akses berbasis peran dan kepemilikan resource: tamu hanya melihat reservasi serta tagihannya sendiri, staf mengelola operasional, admin pembayaran memegang integrasi.</p>
        </div>
        <div class="row g-4 mb-4">
            @php
                $roleCards = [
                    ['name' => 'Tamu', 'icon' => 'bi-person-heart', 'color' => 'var(--lime)', 'desc' => 'Melihat kamar, membuat & mengubah reservasi miliknya, membayar tagihan sendiri.', 'points' => ['Reservasi & tagihan milik sendiri', 'Inisiasi pembayaran', 'Lihat riwayat status']],
                    ['name' => 'Staf Front Desk', 'icon' => 'bi-bell-concierge', 'color' => 'var(--gold)', 'desc' => 'Mengelola reservasi tamu di lapangan: membuat atas nama tamu, check-in, check-out.', 'points' => ['Buat/ubah reservasi tamu', 'Check-in & check-out', 'Kelola data kamar']],
                    ['name' => 'Admin Sistem Reservasi', 'icon' => 'bi-calendar2-week', 'color' => 'var(--teal)', 'desc' => 'Pemilik proses reservasi: penerbitan tagihan, pemantauan operasional, rekonsiliasi.', 'points' => ['Terbitkan tagihan', 'Kelola kamar & tarif', 'Jalankan rekonsiliasi']],
                    ['name' => 'Admin Sistem Pembayaran', 'icon' => 'bi-credit-card-2-front', 'color' => 'var(--coral)', 'desc' => 'Mengelola tagihan, transaksi, simulasi gateway, kredensial integrasi, dan perbaikan rekonsiliasi.', 'points' => ['Inisiasi & simulasi pembayaran', 'Rotasi kredensial klien sistem', 'Rekonsiliasi + repair']],
                    ['name' => 'Manajemen Hotel', 'icon' => 'bi-bar-chart-line', 'color' => 'var(--blue)', 'desc' => 'Visibilitas penuh atas laporan operasional, rekonsiliasi, integrasi, dan audit trail.', 'points' => ['Dashboard & laporan', 'Audit log & integrasi', 'Rekonsiliasi mode laporan']],
                ];
            @endphp
            @foreach ($roleCards as $role)
                <div class="col-md-6 col-xl-4 reveal">
                    <div class="role-card">
                        <span class="role-icon" style="--role-color: {{ $role['color'] }};"><i class="bi {{ $role['icon'] }}"></i></span>
                        <h3>{{ $role['name'] }}</h3>
                        <p>{{ $role['desc'] }}</p>
                        <ul>
                            @foreach ($role['points'] as $point)
                                <li>{{ $point }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endforeach
            <div class="col-md-6 col-xl-4 reveal">
                <div class="role-card bg-ink text-white" style="color:var(--paper)!important;">
                    <span class="role-icon" style="--role-color: var(--lime); color: var(--ink);"><i class="bi bi-key-fill"></i></span>
                    <h3 style="color:var(--paper);">Klien Sistem</h3>
                    <p style="color:rgba(245,240,230,.7);">Akses mesin-ke-mesin dengan API key ter-hash, scope terbatas, dan tanda tangan HMAC untuk callback.</p>
                    <ul style="color:rgba(245,240,230,.85);">
                        <li><code style="color:var(--lime);">reservation-system</code> → invoices:write, invoices:read</li>
                        <li><code style="color:var(--lime);">payment-gateway</code> → payments:callback, payments:read</li>
                        <li><code style="color:var(--lime);">payment-inbound</code> → reservations:write</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="surface p-0 overflow-hidden">
            <div class="table-responsive">
                <table class="matrix-table">
                    <thead>
                        <tr>
                            <th>Endpoint</th>
                            <th>Pemilik / Pemanggil</th>
                            <th>Kredensial</th>
                            <th>Aturan utama</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><code>POST /api/v1/invoices</code></td>
                            <td>Sistem Reservasi → Sistem Pembayaran</td>
                            <td>X-Client-Id + X-API-Key (scope <code>invoices:write</code>)</td>
                            <td>Validasi nominal server, satu tagihan per reservasi, Idempotency-Key.</td>
                        </tr>
                        <tr>
                            <td><code>GET /api/v1/invoices/{invoice}</code></td>
                            <td>Pengguna (pemilik/staf) atau Sistem Reservasi</td>
                            <td>Bearer/Sanctum atau API key (scope <code>invoices:read</code>)</td>
                            <td>Policy kepemilikan: tamu hanya tagihannya sendiri.</td>
                        </tr>
                        <tr>
                            <td><code>PUT /api/v1/payments/{payment}/status</code></td>
                            <td>Payment Gateway → Sistem Pembayaran</td>
                            <td>API key + <code>X-Timestamp</code> + <code>X-Signature</code> HMAC-SHA256</td>
                            <td>TTL timestamp, nominal harus sama, event_id unik (anti-replay), idempoten.</td>
                        </tr>
                        <tr>
                            <td><code>POST /api/v1/reservations/{code}/payment-notifications</code></td>
                            <td>Sistem Pembayaran → Sistem Reservasi</td>
                            <td>API key + HMAC-SHA256 (scope <code>reservations:write</code>)</td>
                            <td>Hanya mengonfirmasi reservasi PENDING bila tagihan & transaksi sudah PAID.</td>
                        </tr>
                        <tr>
                            <td><code>POST /api/v1/invoices/{invoice}/payments</code></td>
                            <td>Tamu pemilik atau Admin Pembayaran</td>
                            <td>Bearer/Sanctum</td>
                            <td>Nominal wajib tepat sama dengan sisa tagihan; Idempotency-Key opsional.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>

<section class="section pt-0" id="keamanan">
    <div class="container">
        <div class="row g-4 align-items-start">
            <div class="col-lg-4">
                <div class="eyebrow">Arsitektur &amp; Keamanan</div>
                <h2 class="section-title">Ketahanan yang <span class="hl-blue">bisa diuji.</span></h2>
                <p class="section-sub">Bukan sekadar alur bahagia. Setiap kegagalan punya jalur yang jelas: ditolak, dicatat, dan bisa direkonsiliasi.</p>
                <div class="surface p-3 p-lg-4 mt-4 bg-ink" style="box-shadow: 8px 8px 0 var(--lime);">
                    <div class="eyebrow" style="color:var(--lime);">Status Terpisah</div>
                    <div class="mt-3 d-grid gap-2 small" style="color:rgba(245,240,230,.85);">
                        <div><strong style="color:var(--paper);">Reservasi:</strong> PENDING → CONFIRMED → CHECKED_IN → CHECKED_OUT, atau CANCELLED / EXPIRED.</div>
                        <div><strong style="color:var(--paper);">Tagihan:</strong> UNPAID → PAID, atau FAILED / EXPIRED / CANCELLED.</div>
                        <div><strong style="color:var(--paper);">Pembayaran:</strong> PENDING → PAID / FAILED.</div>
                    </div>
                    <p class="small mt-3 mb-0" style="color:rgba(245,240,230,.6);">Ketiganya tidak saling menimpa; rekonsiliasi memastikan konsistensi lintas status.</p>
                </div>
            </div>
            <div class="col-lg-8">
                <div class="row g-3">
                    @php
                        $features = [
                            ['icon' => 'bi-fingerprint', 'color' => 'var(--lime)', 'title' => 'Kredensial sistem ter-hash', 'text' => 'API key disimpan sebagai hash SHA-256, signing secret dienkripsi at-rest, scopes dibatasi per klien.'],
                            ['icon' => 'bi-shield-lock', 'color' => 'var(--coral)', 'title' => 'Callback bertanda tangan', 'text' => 'HMAC-SHA256 atas `timestamp.rawBody`, TTL 300 detik, event_id unik untuk mencegah replay, signature invalid ditolak 401.'],
                            ['icon' => 'bi-cash-coin', 'color' => 'var(--gold)', 'title' => 'Validasi nominal berlapis', 'text' => 'Total reservasi = malam × tarif dihitung server. Invoice diverifikasi ulang; pembayaran harus tepat sisa tagihan; callback harus sama dengan transaksi.'],
                            ['icon' => 'bi-arrow-repeat', 'color' => 'var(--teal)', 'title' => 'Idempotensi menyeluruh', 'text' => 'Idempotency-Key pada invoice & pembayaran, event_id unik pada callback, transisi status terminal tidak bisa berubah arah.'],
                            ['icon' => 'bi-lock', 'color' => 'var(--blue)', 'title' => 'Kendali konkurensi', 'text' => 'Transaksi DB + SELECT ... FOR UPDATE, unique constraint, optimistic locking versi reservasi, dan nomor dokumen berurutan.'],
                            ['icon' => 'bi-arrow-left-right', 'color' => 'var(--lime)', 'title' => 'Rekonsiliasi & audit', 'text' => 'Deteksi ketidaksesuaian (mis. lunas tapi reservasi belum terkonfirmasi) dan perbaikan deterministik, tercatat di audit log + integration log.'],
                        ];
                    @endphp
                    @foreach ($features as $feature)
                        <div class="col-md-6 reveal">
                            <div class="feature-tile h-100">
                                <span class="ft-icon" style="--ft-color: {{ $feature['color'] }};"><i class="bi {{ $feature['icon'] }}"></i></span>
                                <h4>{{ $feature['title'] }}</h4>
                                <p>{{ $feature['text'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section pt-0" id="akun-demo">
    <div class="container">
        <div class="cta-band">
            <div class="row g-4 align-items-center">
                <div class="col-lg-6">
                    <div class="eyebrow" style="color:var(--lime);">Coba Sekarang</div>
                    <h2 class="section-title" style="color:var(--paper);">Masuk sebagai salah satu peran demo.</h2>
                    <p style="color:rgba(245,240,230,.75);margin-bottom:1.5rem;">Semua akun demo memakai kata sandi <code style="background:var(--lime);color:var(--ink);padding:.15rem .45rem;border-radius:6px;font-weight:700;">password</code>. Data contoh sudah berisi berbagai status reservasi, tagihan, pembayaran, dan satu kasus untuk didemonstrasikan rekonsiliasinya.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('login') }}" class="btn btn-lime btn-lg"><i class="bi bi-box-arrow-in-right"></i> Buka Halaman Masuk</a>
                        <a href="{{ route('docs') }}" class="btn btn-paper btn-lg"><i class="bi bi-braces"></i> Lihat API Docs</a>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="row g-2">
                        @php
                            $accounts = [
                                ['name' => 'Afdhal Wahid Hamsah', 'role' => 'Tamu', 'email' => 'afdhal@aruna.test'],
                                ['name' => 'Risma Yanti', 'role' => 'Tamu', 'email' => 'risma@aruna.test'],
                                ['name' => 'Viola', 'role' => 'Staf Front Desk', 'email' => 'viola@aruna.test'],
                                ['name' => 'Nurul Hijriah', 'role' => 'Admin Sistem Reservasi', 'email' => 'nurul@aruna.test'],
                                ['name' => 'Budi Santoso', 'role' => 'Admin Sistem Pembayaran', 'email' => 'budi@aruna.test'],
                                ['name' => 'Manajemen Hotel', 'role' => 'Manajemen Hotel', 'email' => 'manajemen@aruna.test'],
                            ];
                        @endphp
                        @foreach ($accounts as $account)
                            <div class="col-sm-6">
                                <div class="surface-flat p-3 h-100" style="background:rgba(245,240,230,.06);border-color:rgba(245,240,230,.25);color:var(--paper);">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="avatar-circle" style="border-color:var(--lime);">{{ strtoupper(substr($account['name'], 0, 1)) }}</span>
                                        <div class="lh-sm">
                                            <div class="fw-bold small" style="color:var(--paper);">{{ $account['name'] }}</div>
                                            <div style="font-size:.68rem;color:var(--lime);font-weight:700;">{{ $account['role'] }}</div>
                                        </div>
                                    </div>
                                    <div class="mono" style="font-size:.7rem;color:rgba(245,240,230,.65);">{{ $account['email'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<footer class="site-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-5">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <img src="{{ asset('logo-mark.svg') }}" width="42" height="42" alt="Aruna">
                    <div>
                        <div class="font-display fw-bold" style="color:var(--paper);letter-spacing:.08em;">ARUNA</div>
                        <div style="font-size:.62rem;letter-spacing:.16em;text-transform:uppercase;">Hospitality Cloud</div>
                    </div>
                </div>
                <p class="small mb-0" style="max-width:26rem;">Proyek UAS Web Service: Integrasi Sistem Reservasi Hotel dan Sistem Pembayaran melalui RESTful API. Laravel 13, MySQL, Blade + Bootstrap, tanpa build step npm.</p>
            </div>
            <div class="col-6 col-lg-2 offset-lg-1">
                <div class="fw-bold small mb-2" style="color:var(--paper);">Navigasi</div>
                <ul class="list-unstyled small d-grid gap-2 mb-0">
                    <li><a href="#kamar">Kamar</a></li>
                    <li><a href="#alur">Alur Integrasi</a></li>
                    <li><a href="#peran">Peran &amp; Akses</a></li>
                    <li><a href="#keamanan">Keamanan</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <div class="fw-bold small mb-2" style="color:var(--paper);">Artefak</div>
                <ul class="list-unstyled small d-grid gap-2 mb-0">
                    <li><a href="{{ route('docs') }}">Dokumentasi OpenAPI</a></li>
                    <li><a href="{{ route('login') }}">Masuk Aplikasi</a></li>
                    <li><a href="{{ url('/api/v1/health') }}">Health Check</a></li>
                    <li><a href="{{ url('/api/v1/meta') }}">Metadata API</a></li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom d-flex flex-wrap justify-content-between gap-2">
            <span>&copy; {{ date('Y') }} Aruna Hospitality Cloud — UAS Web Service Kelompok 5.</span>
            <span>Timezone Asia/Makassar · Rupiah (IDR)</span>
        </div>
    </div>
</footer>
@endsection

@push('scripts')
<script src="{{ asset('js/landing.js') }}" defer></script>
@endpush
