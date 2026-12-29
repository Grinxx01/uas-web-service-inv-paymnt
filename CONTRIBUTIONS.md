# Log Kontribusi Individu — Kelompok 5

**Proyek:** Aruna Hospitality Cloud — UAS Web Service (Integrasi Sistem Reservasi Hotel dan Sistem Pembayaran melalui RESTful API)
**Program Studi:** S1 Informatika, Universitas Mega Buana Palopo · Semester VII · 2026

> **Catatan bukti:** repositori publik tersedia di <https://github.com/Grinxx01/uas-web-service-inv-paymnt> (branch `main`, 10 commit Conventional Commits). Riwayat commit belum memisahkan kontribusi tiap anggota secara individual, sehingga artefak bukti di bawah mengacu pada berkas nyata di proyek yang dapat diperiksa dan dijalankan, serta uraian pembagian kerja pada laporan akhir.

| Nama | NIM | Peran utama |
| --- | --- | --- |
| Afdhal Wahid Hamsah | IK2311059 | Domain Reservasi Hotel & Katalog Kamar |
| Risma Yanti | IK2311031 | Domain Pembayaran, Tagihan & Callback Gateway |
| Viola | IK2311063 | Keamanan API, Autentikasi/Otorisasi & Audit |
| Nurul Hijriah | IK2311026 | Integrasi Antarsistem, UI/UX Klien & Pengujian/Dokumentasi |

---

## 1. Afdhal Wahid Hamsah — IK2311059

**Tugas:** merancang dan mengimplementasikan siklus hidup reservasi hotel, katalog kamar, serta aturan ketersediaan dan tarif.

**Artefak/bukti:**
- `app/Services/ReservationService.php` — perhitungan `nights`, tarif, total server-side, validasi kapasitas, cek tumpang tindih kamar, optimistic locking `version`, transisi status (`PENDING`, `CONFIRMED`, `CHECKED_IN`, `CHECKED_OUT`, `CANCELLED`, `EXPIRED`).
- `app/Http/Controllers/Api/V1/ReservationController.php`, `RoomController.php`, `app/Http/Requests/*Reservation*`, `*Room*`.
- `app/Models/Reservation.php`, `Room.php`, `RoomPolicy.php`, `ReservationPolicy.php`.
- `database/migrations/2026_12_16_150003_create_rooms_table.php`, `..._150005_create_reservations_table.php`, `..._150012_add_guests_to_reservations_table.php`.
- `tests/Feature/ReservationApiTest.php` (7 test) dan bagian kamar pada `tests/Feature/RoomAndIntegrationTest.php`.
- Data demo kamar & reservasi pada `database/seeders/DemoSeeder.php`.

**Hasil:** reservasi tamu dan staf berjalan dengan total yang selalu dihitung server, konflik jadwal ditolak `409 ROOM_UNAVAILABLE`, perubahan dengan versi basi ditolak `409 STALE_RESERVATION`, kamar dengan riwayat reservasi dinonaktifkan alih-alih dihapus, dan reservasi aktif memblokir penghapusan kamar (`ROOM_IN_USE`).

**Kendala:** tipe parameter `CarbonInterface` pada `hasOverlap()` dan perbandingan versi; sempat muncul `TypeError` karena `CarbonImmutable` dari factory. **Tindak lanjut:** memperluas tipe menjadi `CarbonInterface` dan menambah test regresi; seluruh test reservasi lulus. Rule check-in juga diperketat agar tidak bisa sebelum tanggal check-in (diuji pada `ReservationApiTest`).

---

## 2. Risma Yanti — IK2311031

**Tugas:** merancang dan mengimplementasikan modul tagihan, transaksi pembayaran, payment gateway simulasi, callback, notifikasi pembayaran, dan rekonsiliasi.

**Artefak/bukti:**
- `app/Services/InvoiceService.php` — penerbitan tagihan dari reservasi, validasi ulang klaim nominal/tanggal, penolakan tagihan ganda, kedaluwarsa tagihan.
- `app/Services/PaymentService.php` — validasi nominal tepat (`AMOUNT_MISMATCH`, `OVERPAYMENT`), transaksi `PENDING` tunggal, idempotensi, batas waktu pembayaran.
- `app/Services/PaymentCallbackService.php` — verifikasi nominal callback, state transition, event id unik/idempoten, penolakan replay.
- `app/Services/ReservationNotificationService.php` — notifikasi bertanda tangan ke reservasi.
- `app/Services/ReconciliationService.php` — deteksi anomali dan perbaikan deterministik (`RESERVATION_NOT_SYNCED`, tagihan lewat jatuh tempo, dll.).
- `app/Http/Controllers/Api/V1/InvoiceController.php`, `PaymentController.php`, `PaymentCallbackController.php`, `ReservationNotificationController.php`, `ReconciliationController.php`.
- `app/Models/Invoice.php`, `Payment.php`, `PaymentCallback.php`, `ReconciliationRun.php`, policy terkait.
- `database/migrations/2026_12_16_150006`–`150011` (invoice, payments, payment_callbacks, audit_logs, integration_logs, reconciliation_runs).
- `tests/Feature/IntegrationFlowTest.php` (8 test), `app/Console/Commands/ExpireInvoices.php`, `RunReconciliation.php`.

**Hasil:** alur reservasi → tagihan → pembayaran → callback → lunas → reservasi `CONFIRMED` bekerja end-to-end; nominal salah, event ganda, replay event yang pernah ditolak, dan event id yang dipakai ulang ditolak sesuai kode error; rekonsiliasi mode laporan dan repair berjalan dengan izin berbeda; perintah `invoices:expire` mengkedaluwarsakan tagihan/reservasi/pembayaran basi.

**Kendala:** bug akses field status enum pada dashboard (`DashboardController`) dan kompatibilitas tipe Carbon pada service; beberapa raw SQL memakai nama kolom `system` yang merupakan reserved word MySQL sehingga perlu backtick. **Tindak lanjut:** normalisasi enum ke `->value`, pengetatan tipe, dan test khusus untuk replay/rejected event serta expiry; semua lulus.

---

## 3. Viola — IK2311063

**Tugas:** merancang mekanisme keamanan API, autentikasi pengguna dan klien sistem, otorisasi berbasis peran/kepemilikan, penandatanganan request, serta audit.

**Artefak/bukti:**
- `app/Services/SystemClientAuthenticator.php`, `SignatureService.php`, `AuditLogger.php`, `DocumentNumberService.php`.
- `app/Http/Middleware/AuthenticateSystemClient.php`, `AuthenticateAnyClient.php`, `VerifySignedRequest.php`, `EnsureRole.php`, `SecurityHeaders.php`.
- `app/Policies/` — 8 policy (Reservation, Invoice, Payment, Room, ReconciliationRun, SystemClient, IntegrationPolicy/IntegrationLog, AuditLog).
- `app/Http/Controllers/Api/V1/AuthController.php`, `AuditLogController.php`, `UserController.php`, `IntegrationController.php` (bagian klien & log).
- `bootstrap/app.php` (alias middleware, penanganan exception JSON), `app/Providers/AppServiceProvider.php` (Gate, rate limiter, stateful domain dinamis).
- `database/migrations/2026_12_16_150001_add_role_to_users_table.php`, `..._150004_create_system_clients_table.php`.
- `tests/Feature/AuthAccessTest.php` (6 test), pengujian akses pada `IntegrationFlowTest.php` dan `RoomAndIntegrationTest.php`.

**Hasil:** Bearer token/Sanctum dan sesi web stateful berfungsi; endpoint sistem mewajibkan API key dengan scope; callback/notifikasi mewajibkan HMAC-SHA256 `timestamp + "." + rawBody` dengan TTL 300 detik; rahasia klien disimpan hash/terenkripsi dan hanya tampil sekali saat dibuat/dirotasi/dicabut; tamu tidak dapat mengakses objek atau fungsi staf; audit dan integration log mencatat kejadian penting.

**Kendala:** perbedaan format field `role` pada resource pengguna (nilai enum huruf kecil `tamu` vs label tampilan); middleware `auth.any` sempat membaca sesi pengguna tersisa pada pengujian mesin-ke-mesin; `AuditLogger::log()` menerima metadata null. **Tindak lanjut:** menetapkan `role` = nilai enum dan `role_label` = label, memanggil `Auth::forgetGuards()` di skenario pengujian klien sistem, menormalkan metadata, dan menambahkan test role/akses; semua lulus.

---

## 4. Nurul Hijriah — IK2311026

**Tugas:** integrasi antarsistem, kontrak RESTful API dan OpenAPI, klien web (UI/UX), koleksi Postman, laporan akhir, serta koordinasi pengujian.

**Artefak/bukti:**
- `app/Services/SystemIntegrationService.php` — driver `local`/`http`, `requestInvoice`, `sendGatewayCallback`, `notifyReservation`, `simulateGateway`, `callbackSandbox`, `rotateClient`, pencatatan integration log.
- `config/integration.php`, `docs/openapi.yaml` (OpenAPI 3.1.1, 31 path), `config/app.php` (zona waktu Asia/Makassar).
- Klien web: `resources/views/` (landing, login, app shell, docs, layout), `public/js/dashboard.js`, `public/js/landing.js`, `public/js/login.js`, `public/css/app.css`, aset SVG/logo dan vendor lokal di `public/`.
- `app/Http/Controllers/Web/AuthController.php`, `PageController.php`, `routes/web.php`, `routes/console.php`.
- `public/js/dashboard.js` — dashboard dinamis, CRUD kamar, reservasi, tagihan, pembayaran, modal simulasi/sandbox, rekonsiliasi, integrasi, audit, tim.
- `postman/Aruna.postman_collection.json` (84 request, 7 folder) + `postman/Aruna.postman_environment.json`.
- `README.md`, `docs/LAPORAN-AKHIR.md`, `CONTRIBUTIONS.md`.
- `tests/Pest.php` (helper `seedSystemClients`, `systemAuthHeaders`, `signedHeaders`).

**Hasil:** UI web berjalan tanpa npm (Bootstrap/Redoc/font lokal), memanggil REST API nyata dengan cookie sesi + CSRF dan menangani error; `/docs` merender OpenAPI; seluruh 27 test (303 assertion) lulus; Postman Collection mencakup skenario positif, negatif, kontrol akses, idempotensi, HMAC, sandbox, rekonsiliasi, integrasi, audit, dan batas.

**Kendala:** memastikan aset UI tetap lokal tanpa build Node; menyelaraskan enum/format resource dengan UI; menguji signature HMAC di Pest membutuhkan raw body (bukan `postJson` yang memformat ulang); beberapa helper test perlu memilih klien dari config. **Tindak lanjut:** membuat helper `rawJsonCall`/`signedRawCall`, menambahkan seluruh path yang belum terdokumentasi (termasuk `/dashboard/summary`), dan memverifikasi ulang YAML OpenAPI serta route list; semua temuan diperbaiki dan diuji ulang.

---

## 5. Ringkasan Pembagian Kerja dan Verifikasi Silang

| Area | Penanggung jawab utama | Diverifikasi oleh |
| --- | --- | --- |
| Reservasi & kamar | Afdhal | Nurul (test & UI), Viola (policy) |
| Tagihan, pembayaran, callback, rekonsiliasi | Risma | Nurul (Postman/test), Viola (security) |
| Keamanan, auth, policy, audit | Viola | Risma (callback), Afdhal (policy reservasi) |
| Integrasi, UI, OpenAPI, Postman, laporan | Nurul | Semua anggota saat demonstrasi |

**Status verifikasi akhir (versi final):**

- `php artisan migrate:fresh --seed` pada MySQL `inv_paymnt` berhasil.
- `php artisan test` → **27 test / 303 assertion lulus**.
- `docs/openapi.yaml` valid YAML OpenAPI 3.1.1 dengan 31 path, dirender di `/docs` dan dapat diunduh di `/api/openapi.yaml`.
- Postman Collection berisi 84 request dan environment contoh tanpa token Bearer asli (token diisi otomatis saat login).
- Seluruh akun demo dan kredensial yang tercantum adalah data dummy.

**Kesepakatan integritas:** seluruh anggota bertanggung jawab atas kode dan hasil uji, tidak memalsukan bukti, dan siap menjelaskan bagian masing-masing pada tanya jawab individual. Referensi pihak ketiga (Laravel, Sanctum, Pest, Bootstrap, Redoc, OpenAPI, Postman) digunakan sesuai lisensi masing-masing.
