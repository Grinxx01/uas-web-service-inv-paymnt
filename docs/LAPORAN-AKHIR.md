# LAPORAN AKHIR UJIAN AKHIR SEMESTER

**MATA KULIAH WEB SERVICE**

## Integrasi Sistem Reservasi Hotel dan Sistem Pembayaran melalui RESTful API

**Aruna Hospitality Cloud**

---

**Kelompok:** 5

| Nama Anggota | NIM |
| --- | --- |
| Afdhal Wahid Hamsah | IK2311059 |
| Risma Yanti | IK2311031 |
| Viola | IK2311063 |
| Nurul Hijriah | IK2311026 |

**Dosen Pengampu:** Abdul Malik, S.Kom., M.Cs.

**PROGRAM STUDI INFORMATIKA**
**UNIVERSITAS MEGA BUANA PALOPO**
**2026**

---

## Daftar Isi

1. [Pendahuluan](#1-pendahuluan)
2. [Perancangan](#2-perancangan)
3. [Implementasi dan Keamanan](#3-implementasi-dan-keamanan)
4. [Pengujian dan Evaluasi](#4-pengujian-dan-evaluasi)
5. [Dokumentasi dan Integrasi](#5-dokumentasi-dan-integrasi)
6. [Kesimpulan, Keterbatasan, dan Rekomendasi](#6-kesimpulan-keterbatasan-dan-rekomendasi)
7. [Referensi](#7-referensi)
8. [Lampiran Kontribusi](#8-lampiran-kontribusi)

---

## 1. Pendahuluan

### 1.1 Latar Belakang

Sistem reservasi hotel mengelola data kamar, tanggal menginap, identitas tamu, dan status reservasi. Proses pembayaran umumnya dikelola sistem terpisah (sistem pembayaran/billing) yang juga berinteraksi dengan payment gateway. Tanpa kontrak pertukaran data yang baku, kedua sistem dapat memiliki data tagihan dan status pembayaran yang tidak sinkron: reservasi sudah dibatalkan tetapi tagihan masih tertagih, pembayaran sudah diterima gateway tetapi reservasi tetap `PENDING`, atau nominal tagihan berbeda dengan perhitungan sistem reservasi.

Studi kasus UAS ini mengembangkan hasil rancangan UTS menjadi aplikasi utuh **Aruna Hospitality Cloud**: satu aplikasi Laravel yang secara tegas memodelkan **Sistem A (Sistem Reservasi Hotel)** dan **Sistem B (Sistem Pembayaran)** beserta batas integrasi RESTful API, dilengkapi klien web untuk demonstrasi, pengujian otomatis, dokumentasi OpenAPI 3.1.1, dan Postman Collection.

### 1.2 Masalah dan Rumusan Masalah

1. Bagaimana merancang kontrak RESTful API `/api/v1` yang jelas untuk membuat tagihan dari reservasi, membaca tagihan, mencatat pembayaran, menerima callback gateway, dan meneruskan notifikasi pembayaran ke reservasi?
2. Bagaimana menjaga integritas nominal dan status lintas sistem, termasuk mencegah tagihan ganda, pembayaran ganda, callback ganda, dan pembaruan data yang saling menimpa?
3. Bagaimana menerapkan autentikasi, otorisasi fungsi dan kepemilikan objek, serta perlindungan endpoint mesin-ke-mesin (API key, scope, signature HMAC)?
4. Bagaimana menguji alur positif, negatif, integrasi, keamanan, dan konkurensi secara nyata serta mendokumentasikannya agar konsisten dengan implementasi?
5. Bagaimana menyediakan klien web yang benar-benar memanggil API, memproses respons, dan menangani kegagalan?

### 1.3 Tujuan

1. Membangun RESTful API Laravel 13 + Sanctum dengan matriks kepemilikan endpoint yang eksplisit dan status domain terpisah (reservasi, tagihan, pembayaran).
2. Menerapkan aturan bisnis server-side: perhitungan total, validasi nominal, transisi status, kedaluwarsa, dan rekonsiliasi.
3. Menerapkan keamanan berlapis: autentikasi, otorisasi Policy/Gate, isolasi kepemilikan, API key ber-hash, signing secret terenkripsi, HMAC callback, rate limiting, dan audit log.
4. Menyediakan pengujian Pest (27 test, 303 assertion) yang mencakup alur kritis dan kontrol akses.
5. Menyediakan klien web Blade + Bootstrap 5.3 + JavaScript vanilla (tanpa build npm), dokumentasi OpenAPI, laporan, dan Postman Collection.

### 1.4 Ruang Lingkup

- **Katalog kamar:** daftar publik, filter tipe/status/ketersediaan, CRUD kamar oleh staf terkait.
- **Reservasi:** pembuatan oleh tamu/staf, perhitungan malam dan total, cek kapasitas dan tumpang tindih, perubahan dengan optimistic lock, transisi `CHECKED_IN`, `CHECKED_OUT`, `CANCELLED`, kedaluwarsa.
- **Tagihan:** penerbitan dari reservasi (staf atau tamu pemilik saat `PENDING`), validasi ulang klaim data, tagihan ganda ditolak.
- **Pembayaran:** pembuatan transaksi nominal tepat, idempotensi, transaksi PENDING tunggal, simulasi gateway, callback sandbox, callback gateway bertanda tangan.
- **Notifikasi & rekonsiliasi:** notifikasi pembayaran bertanda tangan ke reservasi, rekonsiliasi mode laporan dan mode repair.
- **Integrasi & audit:** integration log, pengelolaan klien sistem (buat/ubah/rotasi/cabut), audit log, direktori pengguna, dashboard per peran.
- **Di luar ruang lingkup:** koneksi payment gateway eksternal nyata, pengiriman email/SMS, deployment publik, dan manajemen pembayaran multi-mata uang.

### 1.5 Aktor dan Kebutuhan Fungsional

| Aktor | Peran kode | Kebutuhan fungsional |
| --- | --- | --- |
| Tamu | `tamu` | Registrasi/login, melihat kamar, membuat/mengubah/membatalkan reservasi miliknya saat `PENDING`, menerbitkan tagihan, membayar tagihan miliknya, melihat riwayatnya. |
| Staf Front Desk | `front_desk` | Mengelola kamar, melihat semua reservasi, membuat reservasi, check-in/out, membatalkan. |
| Admin Sistem Reservasi | `admin_reservasi` | Semua kemampuan staf reservasi + melihat laporan (log integrasi, audit, rekonsiliasi sebagai laporan). |
| Admin Sistem Pembayaran | `admin_pembayaran` | Mengelola klien sistem, simulasi gateway, callback sandbox, rekonsiliasi dengan opsi repair, melihat laporan. |
| Manajemen Hotel | `manajemen` | Melihat dashboard, laporan rekonsiliasi, log integrasi, audit log, daftar klien sistem (read-only). |
| Klien Sistem Reservasi | `system client` scope `invoices:write`, `invoices:read` | Mengirim tagihan (`POST /invoices`) dan membaca tagihan (`GET /invoices/{id}`). |
| Payment Gateway | `system client` scope `payments:callback` | Mengirim callback status pembayaran bertanda tangan. |
| Notifier Sistem Pembayaran | `system client` scope `reservations:write` | Mengirim notifikasi pembayaran bertanda tangan ke reservasi. |

Kebutuhan nonfungsional: respons JSON konsisten, kode status HTTP bermakna, rahasia tidak bocor, perhitungan integral server-side, dapat diuji ulang, dan UI responsif tanpa dependensi build Node.

---

## 2. Perancangan

### 2.1 Arsitektur Integrasi

```
┌──────────────────────────┐        HTTP/JSON          ┌──────────────────────────────┐
│  Klien Web (Blade/JS)    │ ────────────────────────▶ │  RESTful API /api/v1         │
│  /, /login, /app, /docs  │ ◀──────────────────────── │  Laravel 13 + Sanctum        │
└──────────────────────────┘                           └──────────────┬───────────────┘
                                                                      │
                    ┌─────────────────────────────────────────────────┴──────────────────────┐
                    ▼                                                                ▼
      ┌──────────────────────────────┐        signed REST / loopback        ┌──────────────────────────────┐
      │ SISTEM A: Reservasi Hotel    │ ───────────────────────────────────▶ │ SISTEM B: Pembayaran         │
      │ ReservationService           │   POST /invoices (invoices:write)    │ InvoiceService               │
      │ ReservationController        │ ◀─────────────────────────────────── │ PaymentService               │
      │ ReservationNotification...   │   POST /reservations/{code}/         │ PaymentCallbackService       │
      │                              │     payment-notifications (HMAC)     │ ReconciliationService        │
      └──────────────────────────────┘                                      └───────────────┬──────────────┘
                                                                                            │
                                                                       PUT /payments/{number}/status
                                                                       (payments:callback + HMAC)
                                                                                            ▼
                                                                        ┌──────────────────────────────┐
                                                                        │ Payment Gateway (simulasi)   │
                                                                        └──────────────────────────────┘
```

Keputusan penting:

- **Satu aplikasi, dua batas domain.** Memudahkan demonstrasi tanpa dua server terpisah, tetapi pertukaran data tetap melewati lapisan integrasi (`SystemIntegrationService`) dengan kontrak, API key, signature, dan integration log yang sama seperti layanan terpisah.
- **Driver integrasi.** `INTEGRATION_DRIVER=local` (default) memproses pemanggilan antarsistem di dalam proses; `http` mengirim request loopback nyata ke URL `PAYMENT_API_URL`/`RESERVATION_API_URL`. Dengan demikian kontrak HTTP tetap dapat diuji.
- **Status terpisah.** Reservasi (`PENDING`, `CONFIRMED`, `CHECKED_IN`, `CHECKED_OUT`, `CANCELLED`, `EXPIRED`), tagihan (`UNPAID`, `PAID`, `FAILED`, `EXPIRED`, `CANCELLED`), dan pembayaran (`PENDING`, `PAID`, `FAILED`) disimpan pada kolom/tabel masing-masing dan disinkronkan lewat transaksi.
- **Klien web adalah konsumen API.** Halaman `/app` memanggil endpoint `/api/v1` dengan cookie sesi stateful Sanctum dan CSRF token; tidak ada akses langsung ke database dari JavaScript.

### 2.2 Rancangan Basis Data (ERD Ringkas)

```
users (1) ────< reservations (1) ────1 invoices (1) ────< payments (1) ────< payment_callbacks
                    │                   │                     │
                    │                   │                     └── initiated_by_user_id → users
                    └── room_id → rooms │
                                        └── created_by_client_id → system_clients

rooms (1) ────< reservations
document_sequences (prefix, period, last_number)   → penomoran dokumen unik
system_clients (API key hash, signing_secret terenkripsi, scopes JSON)
integration_logs (arah, system, endpoint, request/response, status, signature_valid)
audit_logs (actor, action, subject, description, metadata)
reconciliation_runs (code, period, summary JSON, discrepancies JSON, runner)
personal_access_tokens (Sanctum), sessions, cache
```

Tabel utama dan constraint kunci:

| Tabel | Constraint/inteks penting |
| --- | --- |
| `users` | `email` unik, `role` string enum aplikasi (`tamu`, `front_desk`, `admin_reservasi`, `admin_pembayaran`, `manajemen`). |
| `rooms` | `number` unik, `status`, `type`, `capacity`, `rate_per_night`. |
| `reservations` | `code` unik, `version` optimistic lock, `user_id`, `room_id`, field tamu, `hold_expires_at`, timestamp status. |
| `invoices` | `number` unik, `reservation_id` unik (satu tagihan per reservasi), `amount_paid`, `status`, `due_date`. |
| `payments` | `number` unik, `invoice_id`, `amount`, `method`, `status`, `idempotency_key` unik per tagihan, `initiator_user_id`. |
| `payment_callbacks` | `event_id` unik, `outcome` (`accepted`/`rejected`), `rejection_reason`, `payload`. |
| `system_clients` | `client_id` unik, `key_hash` unik, `key_prefix`, `scopes` JSON, `allowed_ips` JSON. |
| `integration_logs` | Mencatat request/response, signature, durasi, error. |
| `reconciliation_runs` | `code` unik, `summary`, `discrepancies` JSON, `runner_user_id`. |

Seluruh migrasi kompatibel dengan MySQL (aplikasi) dan SQLite (pengujian); status disimpan sebagai string agar tidak bergantung pada `ENUM` MySQL.

### 2.3 Kontrak Endpoint

Total 42 rute API (31 path pada OpenAPI) dengan prefiks `/api/v1`.

| Method | URI | Fungsi | Akses | Sukses |
| --- | --- | --- | --- | --- |
| GET | `/health` | Health check DB/layanan | Publik | 200 |
| GET | `/meta` | Opsi enum, peran, metode, scope, TTL | Publik | 200 |
| POST | `/auth/register` | Registrasi tamu | Publik (throttle) | 201 |
| POST | `/auth/login` | Login API → token Sanctum | Publik (throttle) | 200 |
| GET | `/auth/me` | Profil pengguna aktif | Bearer/Sanctum | 200 |
| POST | `/auth/logout` | Cabut token aktif | Bearer/Sanctum | 200 |
| GET | `/dashboard/summary` | Ringkasan sesuai cakupan peran | Bearer/Sanctum | 200 |
| GET | `/rooms`, `/rooms/{room}` | Katalog & detail kamar | Publik | 200 |
| POST | `/rooms` | Tambah kamar | Front Desk/Admin Reservasi | 201 |
| PUT/PATCH | `/rooms/{room}` | Ubah kamar | Front Desk/Admin Reservasi | 200 |
| DELETE | `/rooms/{room}` | Hapus/nonaktifkan kamar | Front Desk/Admin Reservasi | 200 |
| GET | `/reservations` | Daftar reservasi (tamu: miliknya) | Bearer/Sanctum | 200 |
| POST | `/reservations` | Buat reservasi | Bearer/Sanctum | 201 |
| GET | `/reservations/{code}` | Detail reservasi | Pemilik/staf | 200 |
| PUT/PATCH | `/reservations/{code}` | Ubah reservasi + `version` | Pemilik (PENDING)/staf | 200 |
| POST | `/reservations/{code}/transition` | Cancel/check-in/check-out | Pemilik (cancel PENDING)/staf | 200 |
| POST | `/reservations/{code}/invoice` | Minta Sistem A menerbitkan tagihan | Pemilik/staf | 201/200 |
| POST | `/reservations/{code}/payment-notifications` | Notifikasi pembayaran inbound bertanda tangan | Sistem Pembayaran (`reservations:write`) + HMAC | 200 |
| POST | `/invoices` | Buat tagihan (mesin Sistem A) | Klien sistem (`invoices:write`) | 201/200 |
| GET | `/invoices` | Daftar tagihan | Bearer/Sanctum | 200 |
| GET | `/invoices/{invoice}` | Detail tagihan | Pemilik/staf **atau** klien (`invoices:read`) | 200 |
| POST | `/invoices/{invoice}/payments` | Buat transaksi pembayaran | Admin Pembayaran/pemilik | 201/200 |
| GET | `/payments` | Daftar pembayaran | Bearer/Sanctum (scoped) | 200 |
| GET | `/payments/{payment}` | Detail pembayaran + callback | Pemilik/staf | 200 |
| POST | `/payments/{payment}/simulate` | Simulasi gateway (demo) | Admin Pembayaran | 200 |
| POST | `/payments/{payment}/callback-sandbox` | Uji keamanan callback (demo) | Admin Pembayaran | 200 |
| PUT | `/payments/{number}/status` | Callback status gateway | Payment Gateway (`payments:callback`) + HMAC | 200 |
| GET/POST | `/reconciliation` | Riwayat / jalankan rekonsiliasi | Laporan: Manajemen/Admin; `repair`: Admin Pembayaran | 200/201 |
| GET | `/reconciliation/{run}` | Detail hasil rekonsiliasi | Laporan manajemen | 200 |
| GET | `/integration/logs` | Log lalu lintas antarsistem | Admin Pembayaran/Manajemen/Admin Reservasi | 200 |
| GET/POST | `/integration/clients` | Daftar/buat klien sistem | Lihat: manajemen; Buat: Admin Pembayaran | 200/201 |
| PUT | `/integration/clients/{client}` | Ubah klien | Admin Pembayaran | 200 |
| POST | `/integration/clients/{client}/rotate` | Rotasi kredensial | Admin Pembayaran | 200 |
| POST | `/integration/clients/{client}/revoke` | Cabut klien | Admin Pembayaran | 200 |
| GET | `/audit-logs` | Jejak audit | Peran dengan akses manajemen | 200 |
| GET | `/users` | Direktori pengguna/staf | Bearer/Sanctum | 200 |

Semantik status HTTP: `200` sukses, `201` dibuat, `401` kredensial tidak valid, `403` terautentikasi tetapi tidak berizin, `404` tidak ditemukan, `409` konflik keadaan bisnis, `422` validasi semantik/format, `429` melebihi batas.

Format respons sukses: `{ "message": "...", "data": ... }` (ditambah `meta`/`links` untuk paginasi, serta field tambahan seperti `idempotent`/`created`/`integration_log_id`). Format error: `{ "message": "...", "error": "KODE", ...konteks, "path": "...", "timestamp": "..." }`; validasi memakai `error: VALIDATION_ERROR` dengan `errors` dan `details`.

Kode error domain utama: `AMOUNT_MISMATCH`, `OVERPAYMENT`, `CAPACITY_EXCEEDED`, `INVALID_STAY_RANGE`, `ROOM_UNAVAILABLE`, `STALE_RESERVATION`, `DUPLICATE_INVOICE`, `IDEMPOTENCY_KEY_CONFLICT`, `PAYMENT_IN_PROGRESS`, `CALLBACK_AMOUNT_MISMATCH`, `EVENT_ALREADY_REJECTED`, `EVENT_ID_CONFLICT`, `INVOICE_ALREADY_PAID`, `NOTIFICATION_AMOUNT_MISMATCH`, `INVOICE_NOT_PAID`, `ROOM_IN_USE`, `CLIENT_ALREADY_REVOKED`, `MISSING_API_KEY`, `INVALID_API_KEY`, `CLIENT_REVOKED`, `INSUFFICIENT_SCOPE`, `IP_NOT_ALLOWED`, `MISSING_SIGNATURE`, `INVALID_TIMESTAMP`, `STALE_TIMESTAMP`, `INVALID_SIGNATURE`.

### 2.4 Alur Komunikasi Utama

**A. Reservasi → tagihan → pembayaran → konfirmasi**

```
Tamu            API / Reservasi (Sistem A)             Pembayaran (Sistem B)            Gateway
 │ POST /reservations   │                                       │                          │
 │─────────────────────▶│ buat reservasi PENDING                │                          │
 │ 201 {code,total}     │                                       │                          │
 │ POST /reservations/{code}/invoice                            │                          │
 │─────────────────────▶│ requestInvoice ──POST /invoices──────▶│ validasi klaim & simpan  │
 │                      │◀──────────── 201 {invoice} ───────────│ tagihan UNPAID           │
 │ POST /invoices/{id}/payments (nominal tepat, Idempotency-Key)│                          │
 │─────────────────────────────────────────────────────────────▶│ transaksi PENDING        │
 │ 201 {payment}        │                                       │                          │
 │                      │                                       │◀── PUT /payments/{no}/status (HMAC)
 │                      │                                       │    PAID, amount cocok    │
 │                      │◀── POST /reservations/{code}/payment-notifications (HMAC) ──────│
 │                      │ tagihan PAID → reservasi CONFIRMED    │                          │
```

**B. Verifikasi callback gateway**

1. Middleware `system.client:payments:callback` memvalidasi `X-Client-Id` + `X-API-Key` terhadap hash dan scope.
2. Middleware `signed.request` memeriksa header `X-Timestamp`, `X-Signature`, TTL 300 detik, lalu HMAC-SHA256 atas `timestamp + "." + rawBody` dengan signing secret klien.
3. `PaymentCallbackService` memeriksa `event_id` (unik), nominal (`CALLBACK_AMOUNT_MISMATCH`), status tagihan/pembayaran, serta mengunci baris dengan `lockForUpdate`.
4. Callback `PAID` valid melunasi pembayaran dan tagihan; `SystemIntegrationService::notifyReservation()` mengirim notifikasi bertanda tangan ke reservasi, yang mengubah reservasi `PENDING` menjadi `CONFIRMED`.

---

## 3. Implementasi dan Keamanan

### 3.1 Struktur Kode Utama

| Lapisan | Berkas |
| --- | --- |
| Routing | `routes/api.php`, `routes/web.php`, `routes/console.php` |
| Middleware | `AuthenticateSystemClient`, `AuthenticateAnyClient`, `VerifySignedRequest`, `EnsureRole`, `SecurityHeaders` |
| Controller API (14) | `AuthController`, `HealthController`, `MetaController`, `DashboardController`, `RoomController`, `ReservationController`, `InvoiceController`, `PaymentController`, `PaymentCallbackController`, `ReservationNotificationController`, `ReconciliationController`, `IntegrationController`, `AuditLogController`, `UserController` |
| Controller Web | `Web\AuthController`, `Web\PageController` |
| Service (11) | `ReservationService`, `InvoiceService`, `PaymentService`, `PaymentCallbackService`, `ReservationNotificationService`, `SystemIntegrationService`, `ReconciliationService`, `SystemClientAuthenticator`, `SignatureService`, `AuditLogger`, `DocumentNumberService` |
| Form Request | Seluruh endpoint mutasi memakai FormRequest; validasi pesan Bahasa Indonesia (`lang/id/validation.php`) |
| API Resource | `UserResource`, `RoomResource`, `ReservationResource`, `InvoiceResource`, `PaymentResource`, `PaymentCallbackResource`, `ReconciliationRunResource`, `SystemClientResource`, `IntegrationLogResource`, `AuditLogResource` |
| Policy (8) | `ReservationPolicy`, `InvoicePolicy`, `PaymentPolicy`, `RoomPolicy`, `ReconciliationPolicy`, `SystemClientPolicy`, `IntegrationLogPolicy`, `AuditLogPolicy` |
| Model (11) | `User`, `Room`, `Reservation`, `Invoice`, `Payment`, `PaymentCallback`, `SystemClient`, `IntegrationLog`, `AuditLog`, `ReconciliationRun`, `DocumentSequence` |
| Command | `invoices:expire` (terjadwal tiap menit), `reconciliation:run` (harian 02:00) |

### 3.2 Aturan Bisnis dan Konkurensi

- **Total reservasi server-side:** `nights = selisih hari check_in/check_out`, `total_amount = nights × rate_per_night` dengan tarif disalin dari kamar saat transaksi. Klaim `nights`, `rate_per_night`, `check_in`, `check_out`, `total_amount` pada `POST /invoices` diverifikasi ulang terhadap data reservasi; ketidakcocokan menghasilkan `422 AMOUNT_MISMATCH` dengan rincian `mismatches`.
- **Ketersediaan kamar:** pengecekan tumpang tindih reservasi aktif (selain `CANCELLED`/`EXPIRED`) di dalam transaksi database; konflik → `409 ROOM_UNAVAILABLE`. Kamar non-`AVAILABLE` dan kapasitas terlampaui ditolak.
- **Optimistic locking reservasi:** setiap perubahan menaikkan `version`; klien mengirim `version` yang dilihatnya; versi basi ditolak `409 STALE_RESERVATION`.
- **Pembayaran:** nominal wajib sama dengan sisa tagihan (`AMOUNT_MISMATCH` bila kurang, `OVERPAYMENT` bila lebih). Hanya satu transaksi `PENDING` aktif per tagihan (`PAYMENT_IN_PROGRESS` bila ada transaksi lain); transaksi `PENDING` yang melewati `PAYMENT_TIMEOUT_MINUTES` digagalkan otomatis dan tagihan menjadi `FAILED` (masih dapat dibayar).
- **Idempotensi:** `Idempotency-Key` pada pembuatan tagihan, pembayaran, dan permintaan tagihan reservasi; key yang sama dengan payload yang sama mengembalikan resource yang sama (`idempotent: true`), key sama dengan payload berbeda → `409 IDEMPOTENCY_KEY_CONFLICT`. Callback dan notifikasi idempoten berdasarkan `event_id`.
- **Kedaluwarsa:** `invoices:expire` mengubah tagihan `UNPAID`/`FAILED` yang melewati `due_date` menjadi `EXPIRED`, reservasi `PENDING` yang melewati `hold_expires_at` menjadi `EXPIRED`, dan pembayaran `PENDING` basi menjadi `FAILED`.
- **Rekonsiliasi:** mendeteksi anomali deterministik (pembayaran `PAID` tetapi tagihan belum `PAID`, tagihan `PAID` tetapi reservasi masih `PENDING`, tagihan lewat jatuh tempo, dan sebagainya). Mode laporan hanya mencatat; mode `repair` memperbaiki dalam transaksi dan mencatat audit log.

### 3.3 Autentikasi dan Otorisasi

- **Pengguna:** password bcrypt; API memakai Bearer token Sanctum; UI web memakai guard sesi kustom (`/login`, `/logout`) dan Sanctum stateful cookie untuk panggilan API dari `/app` dengan `X-XSRF-TOKEN`/`X-CSRF-TOKEN`.
- **Kepemilikan objek:** query `visibleTo($user)` pada reservasi/tagihan/pembayaran membatasi tamu ke data miliknya; Policy menolak akses langsung objek milik akun lain dengan `403` (diuji eksplisit).
- **Matriks fungsi per peran:**

| Fungsi | Tamu | Front Desk | Admin Reservasi | Admin Pembayaran | Manajemen |
| --- | --- | --- | --- | --- | --- |
| Kelola kamar | ✗ | ✓ | ✓ | ✗ | ✗ |
| Kelola reservasi/check-in/out | miliknya (terbatas) | ✓ | ✓ | ✗ | ✗ |
| Bayar tagihan | miliknya | ✗ | ✗ | ✓ | ✗ |
| Simulasi gateway/sandbox | ✗ | ✗ | ✗ | ✓ | ✗ |
| Kelola klien sistem | ✗ | ✗ | ✗ | ✓ | lihat saja |
| Log integrasi/klien | ✗ | ✗ | lihat | ✓ | lihat |
| Rekonsiliasi | ✗ | ✗ | laporan | laporan + repair | laporan |
| Audit log | ✗ | ✗ | ✓ | ✓ | ✓ |

### 3.4 Keamanan Endpoint Mesin-ke-Mesin

- **API key:** dibuat acak (`arsk_...`), disimpan hanya sebagai hash SHA-256; prefix ditampilkan untuk identifikasi. Signing secret (`whsec_...`) disimpan terenkripsi dengan cast `encrypted`. Daftar klien tidak pernah mengembalikan hash/secret; saat pembuatan/rotasi, kredensial dikembalikan satu kali.
- **Scope:** `invoices:write`, `invoices:read`, `payments:callback`, `payments:read`, `reservations:write`, `reservations:read`. Scope kurang → `403 INSUFFICIENT_SCOPE`. `allowed_ips` opsional → `403 IP_NOT_ALLOWED`.
- **Signature:** `X-Signature = hex(HMAC-SHA256(secret, X-Timestamp + "." + rawBody))`, verifikasi constant-time; timestamp Unix detik dengan toleransi 300 detik (`STALE_TIMESTAMP`); penolakan dicatat di integration log.
- **Rotasi/pencabutan:** API key lama langsung tidak berlaku; klien tercabut ditolak `401 CLIENT_REVOKED`; pencabutan ganda `409 CLIENT_ALREADY_REVOKED`.

### 3.5 Pemetaan Risiko OWASP API Security Top 10 (2023)

| Risiko | Pengendalian | Bukti uji |
| --- | --- | --- |
| API1 Broken Object Level Authorization | Query scope `visibleTo`, Policy `view/update/pay` | Tamu lain membaca reservasi/tagihan → 403 (`ReservationApiTest`, `IntegrationFlowTest`) |
| API2 Broken Authentication | Sanctum, bcrypt, logout mencabut token, token palsu ditolak | Login salah 401, tanpa token 401, logout 200 |
| API3 Broken Object Property Level Authorization | FormRequest `validated()` whitelist; status/user_id/role ditetapkan server | Klaim `total_amount` salah → 422; tamu tidak bisa set role/status |
| API4 Unrestricted Resource Consumption | Rate limiter login/payment/callback/reconciliation/api, pagination dibatasi | Konfigurasi limiter di `AppServiceProvider`; `per_page` maksimum |
| API5 Broken Function Level Authorization | Gate + middleware role, cek fungsi pada controller | Tamu POST room/simulate/reconciliation → 403; Manajemen repair → 403 |
| API7 SSRF (loopback terbatas) | URL integrasi berasal dari konfigurasi, bukan input pengguna | `config/integration.php` |
| API8 Security Misconfiguration | JSON error konsisten, rahasia di `.env`, rate limit, security headers, `.env` tidak dibagikan | `.env.example` tanpa token asli; `SecurityHeaders` |
| API10 Unsafe Consumption of APIs | Validasi signature, timestamp, nominal, event id, dan status pada callback/notifikasi | Test callback & notifikasi negatif |

---

## 4. Pengujian dan Evaluasi

### 4.1 Lingkungan dan Metode

- Otomatis: **Pest 5** dengan `RefreshDatabase`, SQLite `:memory:`; `php artisan test`.
- Manual/end-to-end: server `php artisan serve` + MySQL `inv_paymnt` hasil `migrate:fresh --seed`; pengujian curl dan UI `/app`; simulasi gateway dan sandbox.
- Koleksi Postman: 7 folder, 84 request dengan assertion untuk dijalankan berurutan melalui Collection Runner.
- Hasil akhir Pest: **27 test lulus dari 27 test, 303 assertion, 0 gagal, 0 error** (±1,3 detik).

### 4.2 Matriks Pengujian (Expected vs Actual)

| ID | Jenis | Skenario / input | Expected | Actual (versi final) | Status |
| --- | --- | --- | --- | --- | --- |
| TC-01 | Positive | Registrasi tamu baru | 201, peran `tamu`, token | 201, token & user `tamu` | PASS |
| TC-02 | Negative | Login password salah | 401 | 401 | PASS |
| TC-03 | Negative | GET reservasi tanpa token | 401 | 401 | PASS |
| TC-04 | Access control | Tamu lain GET/PUT reservasi milik akun lain | 403, data tidak terlihat di daftar | 403, daftar hanya milik sendiri | PASS |
| TC-05 | Positive | Buat reservasi 3 malam tarif 675.000 | 201, `nights=3`, `total=2.025.000`, `PENDING` | Sesuai | PASS |
| TC-06 | Negative | `check_out = check_in` | 422 `VALIDATION_ERROR` | 422 | PASS |
| TC-07 | Negative | Jumlah tamu melebihi kapasitas | 422 `CAPACITY_EXCEEDED` | 422 `CAPACITY_EXCEEDED` | PASS |
| TC-08 | Negative | Reservasi kedua kamar & tanggal tumpang tindih | 409 `ROOM_UNAVAILABLE` | 409 `ROOM_UNAVAILABLE` | PASS |
| TC-09 | Concurrency | Update reservasi dengan `version` basi | 409 `STALE_RESERVATION`, perubahan valid menaikkan versi | 200 versi 2 untuk permintaan valid; 409 untuk versi 1 | PASS |
| TC-10 | Functional | Check-in/out oleh staf setelah lunas & tanggal tiba | 200 `CHECKED_IN` → `CHECKED_OUT`; transisi mundur 409 | Sesuai | PASS |
| TC-11 | Functional | Batalkan reservasi `PENDING` | 200 `CANCELLED` + alasan; tanggal kamar dapat dipesan lagi | Sesuai | PASS |
| TC-12 | Access control | Tamu mencoba transisi check-in | 403 | 403 | PASS |
| TC-13 | Positive | Terbitkan tagihan reservasi | 201 `UNPAID`, nominal sama total reservasi | Sesuai | PASS |
| TC-14 | Negative | `POST /invoices` tanpa API key / scope salah | 401 `MISSING_API_KEY` / 403 `INSUFFICIENT_SCOPE` | Sesuai | PASS |
| TC-15 | Negative | `POST /invoices` klaim `total_amount` salah | 422 `AMOUNT_MISMATCH` dengan `expected` | Sesuai | PASS |
| TC-16 | Idempotency | Replay `POST /invoices` dengan `Idempotency-Key` sama; tanpa key | 200 `idempotent:true`; duplikat tanpa key 409 `DUPLICATE_INVOICE` | Sesuai | PASS |
| TC-17 | Negative | Bayar kurang / lebih | 422 `AMOUNT_MISMATCH` / 422 `OVERPAYMENT` | Sesuai | PASS |
| TC-18 | Positive + idempotency | Bayar tepat dengan key; replay; key baru saat PENDING | 201 `PENDING`; replay 200 `idempotent:true`; key lain 409 `PAYMENT_IN_PROGRESS` | Sesuai | PASS |
| TC-19 | Functional | Admin menjalankan simulasi sukses | 200; payment `PAID`, invoice `PAID`, `amount_paid` penuh, reservasi `CONFIRMED` | Sesuai | PASS |
| TC-20 | Access control | Tamu menjalankan simulasi / sandbox | 403 | 403 | PASS |
| TC-21 | Security | Callback tanpa signature / salah / timestamp basi | 401 `MISSING_SIGNATURE` / `INVALID_SIGNATURE` / `STALE_TIMESTAMP` | Sesuai | PASS |
| TC-22 | Negative | Callback valid tapi nominal salah | 422 `CALLBACK_AMOUNT_MISMATCH`, tercatat `rejected`, status tidak berubah | Sesuai; replay event ditolak 409 `EVENT_ALREADY_REJECTED` | PASS |
| TC-23 | Positive + idempotency | Callback valid `PAID`; replay; event sama di pembayaran lain | 200 `PAID`, reservasi `CONFIRMED`; replay 200 `idempotent:true`; event lain 409 `EVENT_ID_CONFLICT` | Sesuai | PASS |
| TC-24 | Security | Callback sandbox signature invalid, nominal salah, valid | `data.sandbox.http_status` 401 / 422 / 200; status akhir `PAID` | Sesuai | PASS |
| TC-25 | Security | Notifikasi reservasi tanpa signature / nominal salah / valid & replay | 401 / 422 `NOTIFICATION_AMOUNT_MISMATCH` / 200 dan replay `idempotent:true` | Sesuai | PASS |
| TC-26 | Functional | Rekonsiliasi laporan Manajemen; repair Manajemen; repair Admin Pembayaran | 201 temuan `RESERVATION_NOT_SYNCED`; 403 untuk Manajemen; repair 201 `repaired>0`, `unresolved=0`, reservasi `CONFIRMED` | Sesuai | PASS |
| TC-27 | Functional | `invoices:expire` untuk tagihan/reservasi/pembayaran basi | Invoice `EXPIRED`, reservasi `EXPIRED`, payment `FAILED` | Sesuai | PASS |
| TC-28 | Security | CRUD klien sistem: tamu 403; admin 201 (kredensial sekali); daftar tanpa secret; rotasi & cabut | 403; `arsk_`/`whsec_` tampil sekali; kunci lama ditolak 401; klien tercabut nonaktif | Sesuai; `CLIENT_ALREADY_REVOKED` 409 | PASS |
| TC-29 | Functional | CRUD kamar & izin peran; hapus kamar | Tamu 403; kamar tanpa riwayat terhapus; riwayat → `INACTIVE`; reservasi aktif → 409 `ROOM_IN_USE` | Sesuai; validasi input 422 | PASS |
| TC-30 | Access control | Log integrasi & klien untuk tamu/admin reservasi/admin pembayaran/manajemen; filter log | Tamu 403; Admin Reservasi lihat saja; Admin Pembayaran kelola; filter mengembalikan subset benar | Sesuai | PASS |
| TC-31 | Functional | Dashboard tamu vs staf | Tamu hanya data miliknya (1 reservasi/1 tagihan, outstanding 900.000); staf 2 reservasi + kunci kamar dan 6 bulan pendapatan | Sesuai | PASS |
| TC-32 | Access control | Audit log & direktori pengguna | Tamu 403 audit; Admin Reservasi 200 & filter `role=admin_reservasi` | Sesuai | PASS |

Semua nomor test di atas dipetakan ke 27 fungsi test Pest dalam empat berkas:

| Berkas | Jumlah test | Fokus |
| --- | --- | --- |
| `tests/Feature/AuthAccessTest.php` | 6 | Registrasi, login, me, logout, token palsu, akses peran |
| `tests/Feature/ReservationApiTest.php` | 7 | Total server-side, validasi & konflik kamar, IDOR, optimistic lock, check-in/out, pembatalan |
| `tests/Feature/IntegrationFlowTest.php` | 8 | Alur end-to-end, matriks endpoint tagihan, callback HMAC, sandbox, notifikasi, rekonsiliasi, expiry, klien sistem |
| `tests/Feature/RoomAndIntegrationTest.php` | 6 | Health/meta/rooms publik, CRUD & hapus kamar, log/klien integrasi, dashboard, audit/pengguna |

### 4.3 Temuan, Perbaikan, dan Retest

| Temuan | Dampak | Perbaikan | Retest |
| --- | --- | --- | --- |
| `TypeError` pada `ReservationService::hasOverlap()` karena menerima `CarbonImmutable` dari factory/pemanggil | 500 saat update reservasi | Parameter diperluas ke `CarbonInterface`; tipe serupa di `InvoiceService::expireDue` dan `ReconciliationService::run` disesuaikan | Test optimistic lock & expiry lulus |
| `DashboardController` mengakses offset array dengan objek enum status | 500 pada ringkasan dashboard SQLite/MySQL | Normalisasi status ke `->value` sebelum indexing | Test dashboard Peran lulus |
| `AuditLogger::log()` menerima metadata `null` | 500 saat audit login | Metadata dinormalisasi ke `null` bila kosong | Login & audit lulus |
| Test awal mengharapkan `role` = `TAMU`, implementasi mengembalikan nilai enum `tamu` + `role_label` | Assertion test gagal | Kontrak ditetapkan: `role` = nilai enum huruf kecil, `role_label` = label tampilan; test & UI diselaraskan | Test auth lulus |
| Pengujian klien sistem terkena sesi pengguna yang tersisa dari request sebelumnya di test runner | Endpoint `auth.any` mengembalikan 200 alih-alih 403 | Test mesin-ke-mesin memanggil `Auth::forgetGuards()` untuk mensimulasikan request tanpa sesi browser; helper `seedSystemClients()` memakai kredensial uji deterministik | Test matriks kepemilikan endpoint lulus |
| `system` adalah reserved word MySQL pada kolom `integration_logs.system` | Query raw berisiko error sintaks | Kolom di-backtick pada query raw | Migrasi & log integrasi MySQL berjalan |
| Callback DMZ membutuhkan raw body identik dengan signature | `postJson` Laravel memformat ulang JSON sehingga signature tidak cocok | Helper `rawJsonCall`/`signedRawCall` mengirim body mentah dan header tanda tangan | Test HMAC lulus |
| Path `/dashboard/summary` belum ada di OpenAPI | Ketidaksesuaian dokumentasi dengan implementasi | Ditambahkan path, schema `DashboardEnvelope`, dan scope `reservations:read` | Validasi YAML 31 path, render Redoc |

### 4.4 Evaluasi Kualitas API

- **Konsistensi kontrak:** seluruh respons memakai envelope `message`/`data`, error JSON dengan kode mesin, pagination `meta`/`links`, dan Resource untuk menyembunyikan field sensitif (`key_hash`, `signing_secret`).
- **Keterlacakan:** setiap kebutuhan bisnis terhubung ke endpoint, service, policy, test Pest, dan bagian OpenAPI (tabel pada Bagian 5).
- **Kontrol akses:** kombinasi API key/scope, HMAC, Policy, dan kepemilikan objek terbukti lewat test negatif; bukan hanya happy path.
- **Konkurensi:** `lockForUpdate`, unique constraint, dan optimistic lock menghindari tagihan ganda, transaksi ganda, dan lost update.

---

## 5. Dokumentasi dan Integrasi

### 5.1 OpenAPI 3.1.1

- Berkas: `docs/openapi.yaml` (dapat diakses di `/api/openapi.yaml` dan dirender Redoc di `/docs`).
- Memuat 31 path, seluruh method, parameter path/query/header (`Idempotency-Key`, `X-Timestamp`, `X-Signature`), schema request/response, skema keamanan (`bearerAuth`, `systemApiKey` `X-API-Key`, `clientIdHeader` `X-Client-Id`), contoh kode error, dan format envelope.
- Konsistensi diverifikasi dengan `php artisan route:list` (42 rute) dan test Pest yang menguji bentuk respons aktual.
- Kontrak dipelihara sebagai sumber rujukan: perubahan perilaku API harus disertai perubahan YAML dan test.

### 5.2 Integrasi Aplikasi Klien Web

Klien web `/app` adalah aplikasi hash-router yang memuat bootstrap data (pengguna, meta, CSRF, URL) dan memanggil API `/api/v1` melalui `fetch` dengan kredensial sesi + header CSRF. Alur integrasi:

| Layar | Endpoint yang dipanggil | Penanganan kegagalan |
| --- | --- | --- |
| Dashboard | `GET /dashboard/summary` | KPI kosong/error toast; grafik SVG pendapatan 6 bulan |
| Reservasi | `GET/POST/PUT /reservations`, `POST /reservations/{code}/invoice`, `POST /reservations/{code}/transition` | 409 versi basi → muat ulang data; 422 ditampilkan per field; tombol check-in terkunci bila belum lunas/tanggal belum tiba |
| Kamar | `GET /rooms`, `POST/PUT/DELETE /rooms/{id}` | Konfirmasi hapus; `ROOM_IN_USE` ditampilkan; kamar berhistori menjadi `INACTIVE` |
| Tagihan & Pembayaran | `POST /invoices/{id}/payments` dengan `Idempotency-Key`, `POST /payments/{id}/simulate`, `POST /payments/{id}/callback-sandbox` | Nominal salah/overpay ditampilkan; hasil sandbox menampilkan `http_status` dan kode error; tombol simulasi hanya untuk Admin Pembayaran |
| Rekonsiliasi & Integrasi | `GET/POST /reconciliation`, `GET /integration/logs`, CRUD `/integration/clients` + rotate/revoke | Modal kredensial sekali tampil dengan peringatan; aksi repair/kelola hanya untuk peran berwenang |
| Audit & Tim | `GET /audit-logs`, `GET /users` | Filter/pagination; metadata audit ditampilkan via modal |

Contoh pertukaran data (token disamarkan):

```http
POST /api/v1/auth/login HTTP/1.1
Content-Type: application/json

{ "email": "budi@aruna.test", "password": "password", "device_name": "demo-ui" }

HTTP/1.1 200 OK
{ "message": "Login berhasil.", "data": { "user": { "id": 5, "role": "admin_pembayaran", "role_label": "Admin Sistem Pembayaran", "permissions": { "is_staff": true, "can_manage_payments": true, "can_view_management": true, "can_manage_reservations": false } }, "token": "<disamarkan>", "token_type": "Bearer" } }
```

```http
POST /api/v1/invoices HTTP/1.1
X-Client-Id: reservation-system
X-API-Key: <disamarkan>
Idempotency-Key: demo-inv-001
Content-Type: application/json

{ "reservation_id": "RSV-2026-00009", "nights": 2, "rate_per_night": 675000, "total_amount": 1350000 }

HTTP/1.1 201 Created
{ "message": "Tagihan berhasil diterbitkan.", "data": { "id": 17, "number": "INV-2026-00017", "status": "UNPAID", "total_amount": 1350000, "amount_paid": 0, "outstanding_amount": 1350000 }, "created": true, "idempotent": false }
```

```http
PUT /api/v1/payments/PAY-2026-00016/status HTTP/1.1
X-Client-Id: payment-gateway
X-API-Key: <disamarkan>
X-Timestamp: 1790000000
X-Signature: <hmac-sha256 hex 64 karakter>
Content-Type: application/json

{ "event_id": "evt-demo-001", "status": "PAID", "amount": 1350000, "paid_at": "2026-12-16T10:00:00+08:00", "reference": "VA-123456" }
```

Untuk demonstrasi, tangkapan layar halaman `/`, `/login`, `/app`, `/docs`, dan tab Network browser dapat diambil dari aplikasi yang berjalan; seluruh token/secret pada tangkapan layar wajib disamarkan.

### 5.3 Postman Collection

- `postman/Aruna.postman_collection.json` (v2.1): 7 folder, 84 request, 84 script test, mencakup autentikasi semua peran, CRUD kamar, reservasi, tagihan, pembayaran, callback HMAC, sandbox, notifikasi, rekonsiliasi, integrasi, audit, dan kasus batas.
- `postman/Aruna.postman_environment.json`: `base_url`, client ID, kredensial demo lokal, dan variabel token kosong yang diisi otomatis oleh script login (tidak ada Bearer token asli tersimpan).
- Pre-request script callback menghitung HMAC-SHA256 dengan `CryptoJS` atas `timestamp + "." + rawBody` dan mengisi header `X-Timestamp`/`X-Signature`.

---

## 6. Kesimpulan, Keterbatasan, dan Rekomendasi

### 6.1 Kesimpulan

1. RESTful API `/api/v1` berhasil mengintegrasikan alur reservasi hotel dan pembayaran dengan batas kepemilikan endpoint yang tegas, status domain terpisah, dan pertukaran data JSON yang konsisten.
2. Validasi server-side dan mekanisme konkurensi (transaksi + `lockForUpdate`, unique constraint, optimistic lock, idempotency key/event id) mencegah tagihan ganda, pembayaran ganda, callback ganda, dan lost update.
3. Keamanan diterapkan berlapis: Sanctum untuk pengguna, API key ber-hash + scope untuk klien sistem, HMAC-SHA256 dengan TTL untuk callback/notifikasi, Policy/Gate dan scope query untuk kepemilikan objek, serta audit dan integration log.
4. Seluruh 27 test Pest (303 assertion) lulus pada versi final; alur utama juga terverifikasi pada MySQL dan UI web yang memanggil API nyata.
5. Dokumentasi OpenAPI 3.1.1, README, laporan, dan Postman Collection tersedia dan selaras dengan implementasi.

### 6.2 Keterbatasan

- Payment gateway hanya simulasi; belum ada integrasi penyedia eksternal atau rekonsiliasi dengan mutasi bank nyata.
- Driver `http` belum diuji dengan dua instance server terpisah dalam satu pengujian otomatis; default `local` memproses kontrak di dalam aplikasi.
- Notifikasi email/SMS tidak dikirim; pemberitahuan hanya melalui UI dan log.
- Postman Collection disiapkan dan divalidasi strukturnya (JSON valid, 84 request/test), namun eksekusi Collection Runner tidak dijalankan otomatis di lingkungan pengembangan ini; hasil uji otomatis yang tercatat adalah suite Pest dan pengujian manual API/UI.
- Repositori publik <https://github.com/Grinxx01/uas-web-service-inv-paymnt> berisi 10 commit Conventional Commits, tetapi riwayat commit belum memisahkan kontribusi tiap anggota secara individual; bukti kontribusi mengacu pada berkas proyek dan uraian pada `CONTRIBUTIONS.md`.
- Tangkapan layar bergambar dan slide presentasi tidak disematkan dalam laporan Markdown ini; keduanya disiapkan terpisah saat pengumpulan.

### 6.3 Rekomendasi

1. Integrasikan penyedia payment gateway nyata melalui driver/webhook adapter dan verifikasi signature sesuai dokumentasi penyedia.
2. Tambahkan pengujian beban/race condition (misalnya dua request pembayaran bersamaan) dan pengujian dua instance dengan driver `http`.
3. Petakan commit/PR per anggota pada repositori GitHub dan aktifkan CI yang menjalankan `php artisan test`, validasi OpenAPI, dan eksekusi Newman untuk Postman Collection.
4. Kembangkan notifikasi email/WhatsApp, manajemen pajak/diskon, serta laporan keuangan lanjutan untuk peran Manajemen.

---

## 7. Referensi

1. Laravel. (2026). *Laravel Documentation* (Framework 13). https://laravel.com/docs
2. Laravel. (2026). *Laravel Sanctum Documentation*. https://laravel.com/docs/sanctum
3. Pest PHP. (2026). *Pest Documentation*. https://pestphp.com/docs
4. OpenAPI Initiative. (2024). *OpenAPI Specification v3.1.1*. https://spec.openapis.org/oas/v3.1.1
5. OWASP Foundation. (2023). *OWASP API Security Top 10 (2023)*. https://owasp.org/API-Security/
6. Postman. (2026). *Postman Learning Center — Collection Runner, scripts, variables*. https://learning.postman.com/docs/
7. Bootstrap. (2026). *Bootstrap 5.3 Documentation*. https://getbootstrap.com/docs/5.3/
8. Redoc. (2026). *Redoc Documentation*. https://redocly.com/docs/redoc
9. Abdul Malik, S.Kom., M.Cs. (2026). *Panduan Ujian Akhir Semester Berbasis Proyek — Mata Kuliah Web Service*.
10. Kelompok 5. (2026). *Laporan UTS Mata Kuliah Web Service — Integrasi Sistem Reservasi Hotel dan Sistem Pembayaran*.

---

## 8. Lampiran Kontribusi

Ringkasan pembagian tugas (detail bukti, kendala, dan tindak lanjut per anggota ada di `CONTRIBUTIONS.md`):

| Nama | NIM | Fokus | Bukti utama |
| --- | --- | --- | --- |
| Afdhal Wahid Hamsah | IK2311059 | Domain reservasi & kamar | `ReservationService`, `ReservationController`, `RoomController`, migrasi/model reservasi-kamar, `ReservationApiTest` |
| Risma Yanti | IK2311031 | Tagihan, pembayaran, callback, rekonsiliasi | `InvoiceService`, `PaymentService`, `PaymentCallbackService`, `ReservationNotificationService`, `ReconciliationService`, `IntegrationFlowTest`, command expiry |
| Viola | IK2311063 | Keamanan, auth, policy, audit | Middleware keamanan, `SignatureService`, `SystemClientAuthenticator`, 8 Policy, `AuthController`, `AuditLogController`, `AuthAccessTest` |
| Nurul Hijriah | IK2311026 | Integrasi, UI, OpenAPI, Postman, laporan | `SystemIntegrationService`, `docs/openapi.yaml`, views + `public/js/dashboard.js`, aset lokal, Postman Collection, README/laporan |

**Pernyataan integritas akademik:** seluruh kode, data uji, dan bukti dalam laporan ini adalah hasil pekerjaan kelompok dengan referensi pustaka yang dicantumkan. Data akun, kamar, dan transaksi bersifat dummy; tidak ada rahasia produksi atau data pribadi nyata yang disertakan. Setiap anggota siap menjelaskan bagian pekerjaannya dan menjawab pertanyaan teknis pada demonstrasi.
