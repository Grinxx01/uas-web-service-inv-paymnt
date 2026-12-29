# Aruna Hospitality Cloud

**UAS Web Service — Integrasi Sistem Reservasi Hotel dan Sistem Pembayaran melalui RESTful API**

Kelompok 5 · Program Studi S1 Informatika · Universitas Mega Buana Palopo · 2026

| Anggota | NIM |
| Afdhal Wahid Hamsah | IK2311059 |
| Risma Yanti | IK2311031 |
| Viola | IK2311063 |
| Nurul Hijriah | IK2311026 |

Dosen Pengampu: Abdul Malik, S.Kom., M.Cs.

---

## 1. Ringkasan Proyek

Aruna Hospitality Cloud adalah satu aplikasi Laravel 13 yang memodelkan dua sistem terpisah beserta batas integrasinya:

- **Sistem A — Sistem Reservasi Hotel:** katalog kamar, reservasi tamu, siklus status reservasi, penerbitan tagihan, dan penerimaan notifikasi pembayaran.
- **Sistem B — Sistem Pembayaran:** tagihan (invoice), transaksi pembayaran, payment gateway simulasi, callback bertanda tangan, serta rekonsiliasi lintas sistem.

Kedua sistem bertukar data **hanya melalui RESTful API JSON `/api/v1`** dengan kontrak yang sama seperti yang didokumentasikan pada `docs/openapi.yaml`. Antarmuka web (Blade + Bootstrap 5.3 + JavaScript vanilla) berperan sebagai klien HTTP yang memanggil API yang sama dan menampilkan hasilnya secara dinamis.

Fitur utama:

- Autentikasi pengguna dengan **Laravel Sanctum** (Bearer token untuk API/Postman, cookie sesi stateful + CSRF untuk SPA first-party).
- Otorisasi berbasis **Policy/Gate 8 model** + middleware role; isolasi kepemilikan objek untuk tamu.
- **Matriks kepemilikan endpoint** yang eksplisit antara pengguna, klien Sistem Reservasi, Payment Gateway, dan Notifier Sistem Pembayaran.
- Validasi nominal server-side: total reservasi dihitung dari `nights × rate_per_night`, klaim tagihan diverifikasi ulang, pembayaran harus tepat sebesar sisa tagihan.
- **Idempotensi** (`Idempotency-Key` dan `event_id` callback) serta **optimistic locking** (`version` pada reservasi) dan transaksi `lockForUpdate`.
- Callback gateway dan notifikasi pembayaran ditandatangani **HMAC-SHA256** (`X-Timestamp` + `X-Signature`, TTL 300 detik).
- Status terpisah: reservasi, tagihan, dan pembayaran tidak dicampur dalam satu kolom.
- **Rekonsiliasi** mode laporan dan mode perbaikan (`repair`) dengan otorisasi berbeda.
- **Audit log**, **integration log**, pengelolaan klien sistem dengan rotasi/pencabutan kredensial (rahasia hanya ditampilkan sekali).
- Antarmuka demo interaktif: dashboard, CRUD kamar, reservasi, tagihan, pembayaran, simulasi gateway, callback sandbox, rekonsiliasi, log integrasi, klien sistem, audit log, dan direktori tim.
- Dokumentasi **OpenAPI 3.1.1** (`docs/openapi.yaml`) yang dirender Redoc di `/docs`, serta **Postman Collection + Environment** di folder `postman/`.
- Tanpa build step Node/npm: seluruh aset UI (Bootstrap, Bootstrap Icons, font, Redoc) tersedia lokal di `public/`.

---

## 2. Arsitektur dan Kepemilikan Endpoint

```
┌──────────────────────────┐        HTTPS/JSON        ┌───────────────────────────┐
│  Klien Web (Blade + JS)  │ ───────────────────────▶ │  RESTful API /api/v1      │
│  /, /login, /app, /docs  │ ◀─────────────────────── │  Laravel 13 + Sanctum     │
└──────────────────────────┘                          └─────────────┬─────────────┘
                                                                    │
                 ┌──────────────────────────────────────────────────┴───────────────────┐
                 ▼                                                              ▼
   ┌────────────────────────────┐   signed REST (in-process / loopback)   ┌──────────────────────────┐
   │ Sistem A: Reservasi Hotel  │ ──────────────────────────────────────▶ │ Sistem B: Pembayaran     │
   │ ReservationService         │   POST /invoices (invoices:write)       │ InvoiceService           │
   │ ReservationController      │ ◀────────────────────────────────────── │ PaymentService           │
   │ Notification endpoint      │   POST /reservations/{code}/           │ PaymentCallbackService   │
   └────────────────────────────┘     payment-notifications (HMAC)       └────────────┬─────────────┘
                                                                                     │ callback HMAC
                                                                                     ▼
                                                                        ┌──────────────────────────┐
                                                                        │ Payment Gateway (simulasi)│
                                                                        │ PUT /payments/{number}/   │
                                                                        │ status (payments:callback)│
                                                                        └──────────────────────────┘
```

Integrasi `SystemIntegrationService` mendukung dua driver melalui `INTEGRATION_DRIVER`:

- `local` (default): pemanggilan antarsistem diproses di dalam aplikasi tetapi tetap membentuk request, signature, dan `integration_logs` sesuai kontrak HTTP.
- `http`: permintaan dikirim melalui loopback HTTP ke `PAYMENT_API_URL` / `RESERVATION_API_URL` memakai API key dan signature yang sama.

### Matriks kepemilikan endpoint

| Method & URI                                                         | Pemilik / pemanggil                     | Kredensial & syarat                                                              |
| -------------------------------------------------------------------- | --------------------------------------- | -------------------------------------------------------------------------------- |
| `POST /api/v1/invoices`                                              | Sistem A (Reservasi) → Sistem B         | `X-Client-Id` + `X-API-Key`, scope `invoices:write`, mendukung `Idempotency-Key` |
| `GET /api/v1/invoices/{invoice}`                                     | Pengguna pemilik/staf **atau** Sistem A | Bearer/Sanctum **atau** API key scope `invoices:read`                            |
| `PUT /api/v1/payments/{payment:number}/status`                       | Payment Gateway → Sistem B              | API key scope `payments:callback` + HMAC `X-Timestamp`/`X-Signature`             |
| `POST /api/v1/reservations/{reservation:code}/payment-notifications` | Sistem B → Sistem A                     | API key scope `reservations:write` + HMAC `X-Timestamp`/`X-Signature`            |

Endpoint pengguna lain (reservasi, kamar, pembayaran, rekonsiliasi, integrasi, audit, pengguna, dashboard) dijelaskan lengkap di `docs/openapi.yaml` dan `/docs`.

### Peran dan hak akses

| Peran              | Kemampuan utama                                                                                                 |
| ------------------ | --------------------------------------------------------------------------------------------------------------- |
| `tamu`             | CRUD reservasi & perubahan tagihan miliknya selama `PENDING`/dapat dibayar; melihat kamar; membayar tagihannya. |
| `front_desk`       | Mengelola kamar; membuat/mengubah reservasi, check-in, check-out, membatalkan.                                  |
| `admin_reservasi`  | Semua kemampuan staf reservasi + laporan manajemen (log, audit, rekonsiliasi laporan).                          |
| `admin_pembayaran` | Mengelola klien sistem, simulasi gateway, callback sandbox, rekonsiliasi `repair`, laporan manajemen.           |
| `manajemen`        | Akses laporan: dashboard, rekonsiliasi (tanpa repair), log integrasi, audit log, daftar klien (read-only).      |

---

## 3. Teknologi

- PHP 8.3+ (diuji pada PHP 8.5), Laravel Framework 13.x, Laravel Sanctum 4.x, Pest 5.x.
- Basis data aplikasi: **MySQL 8** (`inv_paymnt`); pengujian otomatis: **SQLite `:memory:`** (kompatibel dengan migrasi MySQL).
- UI: Blade, Bootstrap 5.3, Bootstrap Icons, font lokal, Redoc, JavaScript vanilla (tanpa npm/Vite).
- Dokumentasi: OpenAPI 3.1.1 (`docs/openapi.yaml`, `docs/LAPORAN-AKHIR.md`), Postman Collection v2.1.

---

## 4. Instalasi dan Menjalankan Aplikasi

### Prasyarat

- PHP 8.3 atau lebih baru dengan ekstensi `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `curl`.
- Composer.
- MySQL/MariaDB yang berjalan di `127.0.0.1:3306`.

### Langkah

```bash
# 1. Masuk ke folder proyek
cd inv-paymnt

# 2. Pasang dependensi PHP (tidak perlu npm)
composer install

# 3. Siapkan environment
cp .env.example .env
php artisan key:generate

# 4. Buat basis data MySQL (contoh)
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS inv_paymnt CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 5. Sesuaikan kredensial basis data di .env
#    DB_CONNECTION=mysql
#    DB_HOST=127.0.0.1
#    DB_PORT=3306
#    DB_DATABASE=inv_paymnt
#    DB_USERNAME=root
#    DB_PASSWORD=...

# 6. Migrasi + data demo
php artisan migrate:fresh --seed

# 7. Jalankan server
php artisan serve --host=127.0.0.1 --port=8000
```

Buka `http://127.0.0.1:8000`.

Untuk menjalankan scheduler (kedaluwarsa tagihan tiap menit dan rekonsiliasi harian 02:00) di lingkungan produksi:

```bash
php artisan schedule:work
# atau cron: * * * * * cd /path/ke/inv-paymnt && php artisan schedule:run >> /dev/null 2>&1
```

Perintah manual:

```bash
php artisan invoices:expire       # kedaluwarsakan tagihan, reservasi, dan transaksi PENDING yang melewati batas waktu
php artisan reconciliation:run    # jalankan rekonsiliasi mode laporan
php artisan reconciliation:run --repair
```

> **Catatan `.env.example`:** nilai `*_KEY`/`*_SECRET` di `.env.example` adalah kredensial **demo lokal** untuk seeder dan simulator. Jangan dipakai di produksi; rotasi melalui menu Klien Sistem atau ganti nilainya di `.env`, lalu jalankan ulang seeder/rotasi. File `.env` asli tidak dibagikan.

### Akun demo (password semua: `password`)

| Email                  | Peran              | Nama                |
| ---------------------- | ------------------ | ------------------- |
| `afdhal@aruna.test`    | `tamu`             | Afdhal Wahid Hamsah |
| `risma@aruna.test`     | `tamu`             | Risma Yanti         |
| `viola@aruna.test`     | `front_desk`       | Viola               |
| `nurul@aruna.test`     | `admin_reservasi`  | Nurul Hijriah       |
| `budi@aruna.test`      | `admin_pembayaran` | Budi Santoso        |
| `manajemen@aruna.test` | `manajemen`        | Manajemen Hotel     |

### Kredensial klien sistem demo (dari `.env`, disimpan sebagai hash/terenkripsi di DB)

| Client ID            | Scope                                | Kunci demo                                       |
| -------------------- | ------------------------------------ | ------------------------------------------------ |
| `reservation-system` | `invoices:write`, `invoices:read`    | `RESERVATION_SYSTEM_KEY`                         |
| `payment-gateway`    | `payments:callback`, `payments:read` | `PAYMENT_GATEWAY_KEY` + `PAYMENT_GATEWAY_SECRET` |
| `payment-inbound`    | `reservations:write`                 | `PAYMENT_INBOUND_KEY` + `PAYMENT_INBOUND_SECRET` |

Nilai demo dapat dilihat di `.env.example` atau dirotasi melalui aplikasi. Kredensial baru hasil pembuatan/rotasi hanya ditampilkan satu kali.

---

## 5. Halaman Web dan Dokumentasi

| URL                 | Fungsi                                                                                |
| ------------------- | ------------------------------------------------------------------------------------- |
| `/`                 | Landing page hotel, katalog kamar publik, ringkasan statistik.                        |
| `/login`            | Halaman masuk (sesi web).                                                             |
| `/app`              | Aplikasi demo SPA berbasis hash router; memanggil REST API dengan cookie sesi + CSRF. |
| `/docs`             | Dokumentasi interaktif OpenAPI (Redoc).                                               |
| `/api/openapi.yaml` | File kontrak OpenAPI 3.1.1 mentah.                                                    |
| `/api/v1/health`    | Health check layanan dan basis data.                                                  |
| `/api/v1/meta`      | Metadata enum/opsi untuk klien.                                                       |

Alur demo yang disarankan di `/app`:

1. Login sebagai **Tamu**, buat reservasi kamar, lalu terbitkan tagihan dari detail reservasi.
2. Buka detail tagihan, coba bayar dengan nominal kurang/lebih (ditolak 422), lalu bayar tepat (transaksi `PENDING`).
3. Login sebagai **Admin Pembayaran**, buka detail pembayaran, jalankan **Simulasi Gateway** atau **Callback Sandbox** untuk menguji signature dan nominal. Status pembayaran, tagihan, dan reservasi berubah otomatis.
4. Lihat menu **Rekonsiliasi**, **Log Integrasi**, **Klien Sistem**, **Audit Log**, dan **Tim** sesuai peran.
5. Bandingkan setiap respons dengan `/docs` dan jalankan Postman Collection untuk verifikasi kontrak.

---

## 6. Pengujian

Pengujian otomatis menggunakan Pest dan `RefreshDatabase` dengan SQLite in-memory (lihat `phpunit.xml`), sehingga tidak mengganggu data MySQL.

```bash
php artisan test
```

Hasil versi final:

- **27 test**, **303 assertion**, semuanya lulus.
- Cakupan utama:
    - `tests/Feature/AuthAccessTest.php` — registrasi, login, profil, logout, penolakan token, dan otorisasi peran.
    - `tests/Feature/ReservationApiTest.php` — perhitungan total server-side, validasi tanggal/kapasitas, konflik jadwal kamar, isolasi kepemilikan, optimistic locking, check-in/out, pembatalan.
    - `tests/Feature/IntegrationFlowTest.php` — alur reservasi → tagihan → pembayaran → simulasi → terkonfirmasi; matriks kepemilikan endpoint; idempotensi; signature/timestamp/amount callback; replay event; sandbox; notifikasi bertanda tangan; rekonsiliasi laporan/repair; kedaluwarsa; pengelolaan klien sistem.
    - `tests/Feature/RoomAndIntegrationTest.php` — health/meta/katalog publik, CRUD kamar dan izinnya, nonaktifkan vs hapus kamar, log & klien integrasi, dashboard per peran, audit log, direktori pengguna.

Untuk data uji manual di MySQL:

```bash
php artisan migrate:fresh --seed
```

### Postman Collection — Tutorial Uji API

Koleksi berisi **7 folder dan 84 request** dengan assertion/test script untuk skenario positif, negatif, kontrol akses, idempotensi, callback HMAC, sandbox, notifikasi, rekonsiliasi, integrasi, audit, dan kasus batas. Token login disimpan otomatis ke environment saat runtime; tidak ada token asli yang ditulis di file.

#### Langkah 1 — Persiapan

Pastikan aplikasi sudah berjalan dan basis data sudah di-seed:

```bash
php artisan migrate:fresh --seed
php artisan serve --host=127.0.0.1 --port=8000
```

Instal [Postman](https://www.postman.com/downloads/) (desktop lebih disarankan karena memakai sandbox `CryptoJS` yang dibutuhkan request callback).

#### Langkah 2 — Impor Collection dan Environment

1. Buka Postman → menu **Import** (tombol kiri atas).
2. Impor dua file berikut sekaligus:
    - `postman/Aruna.postman_collection.json`
    - `postman/Aruna.postman_environment.json`
3. Klik ikon **Eye/Environment** (kanan atas) → pilih **Aruna Lokal (UAS)** agar environment aktif.
4. Periksa variabel environment:

| Variabel                                                                                                                 | Nilai                                        | Keterangan                                                                  |
| ------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------- | --------------------------------------------------------------------------- |
| `base_url`                                                                                                               | `http://localhost:8000/api/v1`               | Ubah port/host bila server berbeda.                                         |
| `reservation_client_id` / `reservation_api_key`                                                                          | `reservation-system` / `arsk_...`            | Kredensial demo Sistem Reservasi (scope `invoices:write`, `invoices:read`). |
| `gateway_client_id` / `gateway_api_key` / `gateway_secret`                                                               | `payment-gateway` / `arsk_...` / `whsec_...` | Kredensial demo Payment Gateway (scope `payments:callback`).                |
| `inbound_client_id` / `inbound_api_key` / `inbound_secret`                                                               | `payment-inbound` / `arsk_...` / `whsec_...` | Kredensial demo Notifier Pembayaran (scope `reservations:write`).           |
| `token_tamu`, `token_tamu_lain`, `token_admin_reservasi`, `token_admin_pembayaran`, `token_manajemen`, `token_tamu_baru` | kosong                                       | Diisi otomatis oleh request login.                                          |

> Nilai kredensial di atas adalah kredensial **demo lokal** dari `.env.example`. Bila Anda merotasi/mengubah kunci di aplikasi, samakan nilainya di environment Postman.

#### Langkah 3 — Jalankan Semua (Disarankan)

1. Klik koleksi **Aruna Hospitality Cloud — Integrasi Reservasi & Pembayaran (UAS)** → ikon titik tiga → **Run**.
2. Di Collection Runner, pastikan environment **Aruna Lokal (UAS)** terpilih.
3. Klik **Run Aruna...** — seluruh request berjalan berurutan (folder 01 → 07) karena request berikutnya memakai variabel yang diisi request sebelumnya (token, `room_id`, `reservation1_code`, `invoice1_id`, `payment1_number`, dst.).
4. Hasil tiap request menampilkan status assertion hijau/merah; semua **84 request** harus PASS saat data baru di-seed.

> Jalankan ulang dari data segar bila ingin hasil bersih: `php artisan migrate:fresh --seed`, lalu ulangi Runner.

#### Langkah 4 — Uji Manual per Request (Alternatif)

Jika ingin menguji endpoint satu per satu, ikuti urutan berikut (jangan lompat, karena variabel antar-request saling bergantung):

1. **Ambil token** — buka folder `01 • Sistem & Autentikasi`:
    - `Login Tamu (afdhal)` → **Send**. Respons `200`, dan variabel `token_tamu` terisi otomatis (cek di tab **Environment**).
    - `Login Admin Pembayaran (budi)` → **Send** untuk mengisi `token_admin_pembayaran`.
2. **Buat kamar uji** — folder `02 • Kamar, Reservasi & Tagihan`:
    - `Tambah kamar (Admin Reservasi)` → **Send** (`201`; variabel `room_id` terisi).
3. **Buat reservasi** — `Buat reservasi (Tamu)` → **Send** (`201`, status `PENDING`; variabel `reservation1_code` dan `reservation1_total` terisi).
4. **Terbitkan tagihan** — `Terbitkan tagihan reservasi` → **Send** (`201`, `UNPAID`; variabel `invoice1_id`, `invoice1_amount` terisi).
5. **Bayar** — folder `03 • Pembayaran & Idempoten`:
    - `Buat transaksi pembayaran exact` → **Send** (`201`, status `PENDING`; variabel `payment1_id`, `payment1_number` terisi).
    - Coba juga `Bayar kurang dari tagihan` (`422 AMOUNT_MISMATCH`) dan `Bayar melebihi tagihan` (`422 OVERPAYMENT`).
6. **Lunasi lewat gateway** — `Simulasi gateway sukses (Admin Pembayaran)` → **Send** (`200`; pembayaran `PAID`). Lalu `Reservasi terkonfirmasi otomatis` → **Send** untuk melihat reservasi menjadi `CONFIRMED`.
7. **Uji callback bertanda tangan** — folder `04 • Integrasi Sistem, HMAC & Sandbox`:
    - `Callback gateway valid (PAID)` → **Send**. Pre-request script menghitung `X-Signature` HMAC-SHA256 otomatis dari `timestamp + "." + rawBody`; respons `200`.
    - `Replay callback dengan event_id sama` → **Send**; respons `200` dengan `idempotent: true`.
    - `Callback dengan signature salah` → **Send**; respons `401 INVALID_SIGNATURE`.
8. **Uji kontrol akses** — `Tamu mencoba simulasi gateway` (`03`) atau `Log integrasi (Tamu ditolak)` (`05`) → **Send**; respons `403`.

#### Langkah 5 — Uji Endpoint Mesin-ke-Mesin Secara Manual (Tanpa Koleksi)

Untuk membuktikan kontrak API key + signature dari luar koleksi (misalnya dengan cURL), hitung signature sendiri:

```bash
BODY='{"event_id":"evt-manual-1","status":"PAID","amount":1350000}'
TS=$(date +%s)
SIG=$(echo -n "${TS}.${BODY}" | openssl dgst -sha256 -hmac "whsec_gw_9a4c1e7f3b8d2a6c0e5f9b1d" | awk '{print $2}')

curl -X PUT "http://127.0.0.1:8000/api/v1/payments/PAY-2026-00016/status" \
  -H "X-Client-Id: payment-gateway" \
  -H "X-API-Key: arsk_gw_7b3e9d1c5a8f2e4d6c0b9a3f" \
  -H "X-Timestamp: ${TS}" \
  -H "X-Signature: ${SIG}" \
  -H "Content-Type: application/json" \
  -d "$BODY"
```

Ganti nomor pembayaran dan nominal dengan data yang benar-benar ada. Untuk endpoint yang memerlukan login pengguna, ambil token dari `Login ...` di atas lalu kirim header `Authorization: Bearer <token>`.

#### Tips dan Pemecahan Masalah

- **`base_url` salah** → semua request gagal koneksi; perbaiki di tab Environment.
- **Assertion merah karena data berulang** (misal `DUPLICATE_INVOICE`, `ROOM_IN_USE`) → jalankan `php artisan migrate:fresh --seed` lalu ulangi Runner.
- **`429 Too Many Requests`** → ini memang pengujian rate limit; tunggu ±60 detik atau jalankan ulang setelah data segar.
- **Request callback gagal signature** → pastikan `gateway_secret` di environment sama dengan `PAYMENT_GATEWAY_SECRET` di `.env`; jangan mengubah isi body setelah pre-request script (script menghitung HMAC dari body final).
- **Lihat variabel terisi** → buka ikon mata (Environment) atau tab **Console** Postman (Ctrl/Cmd + Alt + C) untuk melihat `pm.environment` saat request berjalan.

---

## 7. Keamanan yang Diterapkan

- **Autentikasi:** password di-hash (bcrypt), token Sanctum dapat dicabut saat logout; SPA memakai cookie sesi stateful dan CSRF token (`X-XSRF-TOKEN`); API memakai Bearer token.
- **Otorisasi:** 8 Policy (Reservation, Invoice, Payment, Room, ReconciliationRun, SystemClient, IntegrationLog, AuditLog) + middleware role; kepemilikan objek diperiksa pada query dan Policy (bukan hanya menyembunyikan data di UI).
- **Validasi input:** seluruh endpoint memakai FormRequest; field terlarang diabaikan; status, peran, nominal, dan total dihitung/ditetapkan server.
- **API key klien sistem:** disimpan sebagai hash SHA-256; signing secret disimpan terenkripsi; rotasi/pencabutan langsung membatalkan kredensial lama; daftar klien tidak pernah mengembalikan rahasia; rahasia baru hanya dikembalikan sekali.
- **Signature callback/notifikasi:** HMAC-SHA256 atas `X-Timestamp + "." + rawBody`, TTL 300 detik, perbandingan constant-time, idempotensi berbasis `event_id`, pencatatan penolakan ke integration log.
- **Integritas transaksi:** transaksi database dengan `lockForUpdate` (urutan kunci reservasi → tagihan → pembayaran), unique constraint (nomor dokumen, kode reservasi, idempotency key per invoice, event_id callback), optimistic locking `version`.
- **Rate limiting:** login (10/menit per email+IP), pembayaran (30/menit per pengguna), callback (120/menit per klien+IP), rekonsiliasi (10/menit), API umum (120/menit).
- **Hardening respons:** error JSON konsisten tanpa stack trace saat produksi, security headers, `APP_DEBUG=false` untuk deployment, `.env` tidak dibagikan.

---

## 8. Struktur Folder Penting

```
app/
  Console/Commands/         invoices:expire, reconciliation:run
  Enums/                    ReservationStatus, InvoiceStatus, PaymentStatus, UserRole, RoomType, ...
  Http/Controllers/Api/V1/  14 controller API
  Http/Controllers/Web/     landing/app/docs/openapi + auth sesi
  Http/Middleware/          system.client, signed.request, auth.any, role, security headers
  Http/Requests/            validasi seluruh endpoint
  Http/Resources/           representasi JSON konsisten
  Models/                   11 model Eloquent
  Policies/                 8 policy
  Services/                 ReservationService, InvoiceService, PaymentService,
                            PaymentCallbackService, ReservationNotificationService,
                            SystemIntegrationService, ReconciliationService, SignatureService, ...
config/integration.php      konfigurasi integrasi, TTL, batas waktu, klien demo
database/migrations/        skema tabel (kompatibel MySQL & SQLite)
database/seeders/           DemoSeeder (akun, kamar, transaksi, log)
docs/
  openapi.yaml              kontrak OpenAPI 3.1.1
  LAPORAN-AKHIR.md          laporan akhir proyek
postman/
  Aruna.postman_collection.json
  Aruna.postman_environment.json
public/
  css/app.css, js/dashboard.js, js/landing.js, js/login.js
  assets/ (logo & ilustrasi SVG buatan sendiri, vendor lokal Bootstrap/Redoc/font)
resources/views/            landing, login, app shell, docs, layout
routes/api.php              seluruh endpoint RESTful v1
routes/web.php              halaman web
tests/Feature/              4 berkas Pest, 27 test
README.md
CONTRIBUTIONS.md            log kontribusi individu
```

---

## 9. Keterbatasan dan Catatan Pengembangan

- Payment gateway bersifat **simulasi** (mode demo); tidak terhubung ke penyedia pembayaran eksternal.
- Driver integrasi `local` menjalankan kontrak antarsistem secara in-process; driver `http` membutuhkan server yang dapat saling memanggil pada URL yang dikonfigurasi.
- Notifikasi email/SMS tidak dikirim; notifikasi ditampilkan di UI dan dicatat.
- Proyek dikembangkan pada lingkungan tanpa repositori Git awal; bukti kontribusi dirinci berdasarkan modul/artefak di `CONTRIBUTIONS.md` dan sebaiknya dicatat dalam commit/PR saat finalisasi repositori kampus.
- Seluruh data akun, kamar, dan transaksi adalah data dummy.

---

## 10. Referensi Artefak

- Laporan akhir: [`docs/LAPORAN-AKHIR.md`](docs/LAPORAN-AKHIR.md)
- Kontrak API: [`docs/openapi.yaml`](docs/openapi.yaml) (tampilan interaktif `/docs`)
- Koleksi Postman: [`postman/Aruna.postman_collection.json`](postman/Aruna.postman_collection.json)
- Environment Postman: [`postman/Aruna.postman_environment.json`](postman/Aruna.postman_environment.json)
- Log kontribusi: [`CONTRIBUTIONS.md`](CONTRIBUTIONS.md)
- Laporan UTS dan panduan UAS menjadi acuan ruang lingkup dan rubrik.

Dokumentasi Laravel, Sanctum, Pest, OpenAPI Specification 3.1.1, dan Postman digunakan sebagai referensi teknis.
