<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\RoomStatus;
use App\Enums\RoomType;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\SystemClient;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\ReservationService;
use App\Services\SystemIntegrationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedClients();
        $users = $this->seedUsers();
        $rooms = $this->seedRooms();

        if (Reservation::query()->exists()) {
            return;
        }

        $this->seedDemoTransactions($users, $rooms);
    }

    private function seedClients(): void
    {
        foreach (config('integration.clients') as $client) {
            $plainKey = (string) $client['key'];

            $model = SystemClient::query()->firstOrNew(['client_id' => $client['client_id']]);
            $model->fill([
                'name' => $client['name'],
                'key_hash' => SystemClient::hashKey($plainKey),
                'key_prefix' => substr($plainKey, 0, 14),
                'signing_secret' => $client['secret'] ?? null,
                'scopes' => $client['scopes'],
                'allowed_ips' => $client['allowed_ips'] ?? null,
                'is_active' => true,
                'revoked_at' => null,
            ])->save();
        }
    }

    /**
     * @return array<string, User>
     */
    private function seedUsers(): array
    {
        $people = [
            'afdhal' => ['name' => 'Afdhal Wahid Hamsah', 'email' => 'afdhal@aruna.test', 'role' => UserRole::Tamu, 'phone' => '081234560101'],
            'risma' => ['name' => 'Risma Yanti', 'email' => 'risma@aruna.test', 'role' => UserRole::Tamu, 'phone' => '081234560102'],
            'viola' => ['name' => 'Viola', 'email' => 'viola@aruna.test', 'role' => UserRole::FrontDesk, 'phone' => '081234560103'],
            'nurul' => ['name' => 'Nurul Hijriah', 'email' => 'nurul@aruna.test', 'role' => UserRole::AdminReservasi, 'phone' => '081234560104'],
            'budi' => ['name' => 'Budi Santoso', 'email' => 'budi@aruna.test', 'role' => UserRole::AdminPembayaran, 'phone' => '081234560105'],
            'manajemen' => ['name' => 'Manajemen Hotel', 'email' => 'manajemen@aruna.test', 'role' => UserRole::Manajemen, 'phone' => '081234560106'],
        ];

        $users = [];

        foreach ($people as $key => $person) {
            $user = User::query()->updateOrCreate(
                ['email' => $person['email']],
                [
                    'name' => $person['name'],
                    'password' => Hash::make('password'),
                    'role' => $person['role'],
                    'phone' => $person['phone'],
                    'email_verified_at' => now(),
                    'is_active' => true,
                ],
            );

            $users[$key] = $user;
        }

        return $users;
    }

    /**
     * @return array<string, Room>
     */
    private function seedRooms(): array
    {
        $rooms = [
            ['number' => '101', 'name' => 'Cendana 101', 'type' => RoomType::Standard, 'capacity' => 2, 'rate_per_night' => 450000, 'floor' => 1, 'image_variant' => 'standard', 'description' => 'Kamar standard hangat dengan tempat tidur queen dan jendela menghadap taman internal.', 'amenities' => ['Wi-Fi 100 Mbps', 'AC', 'Smart TV 43"', 'Air panas', 'Meja kerja']],
            ['number' => '102', 'name' => 'Melati 102', 'type' => RoomType::Standard, 'capacity' => 2, 'rate_per_night' => 450000, 'floor' => 1, 'image_variant' => 'standard', 'description' => 'Kamar standard nyaman untuk perjalanan bisnis singkat dengan akses cepat ke lobi.', 'amenities' => ['Wi-Fi 100 Mbps', 'AC', 'Smart TV 43"', 'Air panas']],
            ['number' => '201', 'name' => 'Kamboja 201', 'type' => RoomType::Deluxe, 'capacity' => 2, 'rate_per_night' => 675000, 'floor' => 2, 'image_variant' => 'deluxe', 'description' => 'Kamar deluxe lebih luas dengan balkon kecil dan kursi santai menghadap kolam.', 'amenities' => ['Wi-Fi 100 Mbps', 'AC', 'Smart TV 50"', 'Balkon', 'Mini bar', 'Air panas']],
            ['number' => '202', 'name' => 'Seroja 202', 'type' => RoomType::Deluxe, 'capacity' => 2, 'rate_per_night' => 675000, 'floor' => 2, 'image_variant' => 'deluxe', 'description' => 'Kamar deluxe sudut dengan pencahayaan alami melimpah dan area duduk terpisah.', 'amenities' => ['Wi-Fi 100 Mbps', 'AC', 'Smart TV 50"', 'Balkon', 'Mini bar', 'Brankas']],
            ['number' => '301', 'name' => 'Anggrek 301', 'type' => RoomType::Family, 'capacity' => 4, 'rate_per_night' => 950000, 'floor' => 3, 'image_variant' => 'family', 'description' => 'Kamar keluarga dengan dua tempat tidur queen dan area bermain anak yang aman.', 'amenities' => ['Wi-Fi 100 Mbps', 'AC', 'Smart TV 55"', '2 Queen Bed', 'Bathtub', 'Mini bar']],
            ['number' => '302', 'name' => 'Teratai 302', 'type' => RoomType::Family, 'capacity' => 4, 'rate_per_night' => 950000, 'floor' => 3, 'image_variant' => 'family', 'description' => 'Kamar keluarga menghadap taman dengan balkon luas dan meja makan kecil.', 'amenities' => ['Wi-Fi 100 Mbps', 'AC', 'Smart TV 55"', '2 Queen Bed', 'Balkon', 'Bathtub']],
            ['number' => '401', 'name' => 'Singgasana 401', 'type' => RoomType::Suite, 'capacity' => 3, 'rate_per_night' => 1450000, 'floor' => 4, 'image_variant' => 'suite', 'description' => 'Suite dengan ruang tamu terpisah, bathub rendam, dan pemandangan matahari terbenam.', 'amenities' => ['Wi-Fi 100 Mbps', 'AC', 'Smart TV 65"', 'Ruang tamu', 'Bathtub', 'Mini bar', 'Layanan kamar 24 jam']],
            ['number' => '501', 'name' => 'Skyline 501', 'type' => RoomType::Executive, 'capacity' => 3, 'rate_per_night' => 2100000, 'floor' => 5, 'image_variant' => 'executive', 'description' => 'Kamar eksekutif di lantai teratas dengan jendela panorama kota dan akses lounge.', 'amenities' => ['Wi-Fi 100 Mbps', 'AC', 'Smart TV 75"', 'Panorama kota', 'Akses lounge', 'Bathtub', 'Butler']],
        ];

        $result = [];

        foreach ($rooms as $room) {
            $result[$room['number']] = Room::query()->updateOrCreate(
                ['number' => $room['number']],
                $room + ['status' => RoomStatus::Available],
            );
        }

        return $result;
    }

    /**
     * @param  array<string, User>  $users
     * @param  array<string, Room>  $rooms
     */
    private function seedDemoTransactions(array $users, array $rooms): void
    {
        /** @var ReservationService $reservations */
        $reservations = app(ReservationService::class);
        /** @var PaymentService $payments */
        $payments = app(PaymentService::class);
        /** @var SystemIntegrationService $integration */
        $integration = app(SystemIntegrationService::class);
        /** @var InvoiceService $invoices */
        $invoices = app(InvoiceService::class);

        $today = Carbon::today();

        $book = function (User $actor, Room $room, Carbon $checkIn, int $nights, ?string $notes = null) use ($reservations): Reservation {
            return $reservations->create([
                'room_id' => $room->id,
                'check_in' => $checkIn->toDateString(),
                'check_out' => $checkIn->copy()->addDays($nights)->toDateString(),
                'guests' => 1,
                'guest_name' => $actor->name,
                'guest_email' => $actor->email,
                'guest_phone' => $actor->phone,
                'notes' => $notes,
            ], $actor);
        };

        $issue = fn (Reservation $reservation): Invoice => $integration->requestInvoice($reservation)['invoice'];

        $pay = function (Reservation $reservation, Invoice $invoice, User $actor, string $outcome, PaymentMethod $method = PaymentMethod::VirtualAccount) use ($payments): Payment {
            $result = $payments->initiate($invoice, $actor, [
                'amount' => $invoice->outstandingAmount(),
                'method' => $method->value,
            ], 'seed:'.$reservation->code.':'.$outcome.':'.uniqid());

            $paymentRequest = $result['payment'];

            $inv = app(SystemIntegrationService::class);
            $inv->simulateGateway($paymentRequest, $outcome, $outcome === 'failed' ? 'INSUFFICIENT_FUNDS' : null);

            return $paymentRequest->fresh();
        };

        // 1. Afdhal — alur penuh berhasil, kamar 101, 2 malam, terkonfirmasi.
        $r1 = $book($users['afdhal'], $rooms['101'], $today->copy()->addDays(2), 2, 'Late check-in sekitar pukul 21.00.');
        $i1 = $issue($r1);
        $pay($r1, $i1, $users['afdhal'], 'success', PaymentMethod::VirtualAccount);

        // 2. Risma — percobaan pertama gagal, percobaan kedua berhasil (kamar 201, 3 malam).
        $r2 = $book($users['risma'], $rooms['201'], $today->copy()->addDays(5), 3, 'Minta kamar lantai rendah bila tersedia.');
        $i2 = $issue($r2);
        $pay($r2, $i2->fresh(), $users['risma'], 'failed', PaymentMethod::Qris);
        $i2 = $i2->fresh();
        $pay($r2, $i2, $users['risma'], 'success', PaymentMethod::BankTransfer);

        // 3. Risma — menunggu pembayaran: invoice terbit, transaksi PENDING belum ada callback.
        $r3 = $book($users['risma'], $rooms['301'], $today->copy()->addDays(8), 2, 'Butuh baby crib.');
        $i3 = $issue($r3);
        $payments->initiate($i3, $users['risma'], [
            'amount' => $i3->outstandingAmount(),
            'method' => PaymentMethod::Qris->value,
        ], 'seed:'.$r3->code.':pending');

        // 4. Afdhal — sudah check-in hari ini di suite 401 (2 malam).
        $r4 = $book($users['afdhal'], $rooms['401'], $today->copy(), 2, 'Anniversary celebration.');
        $i4 = $issue($r4);
        $pay($r4, $i4, $users['afdhal'], 'success', PaymentMethod::VirtualAccount);
        $reservations->transition($r4->fresh(), ReservationStatus::CheckedIn->value, ['version' => $r4->fresh()->version], $users['viola']);

        // 5. Risma — dibatalkan sebelum bayar (kamar 202).
        $r5 = $book($users['risma'], $rooms['202'], $today->copy()->addDays(10), 1, null);
        $i5 = $issue($r5);
        $reservations->cancel($r5->fresh(), $users['risma'], 'Rencana perjalanan berubah.', $r5->fresh()->version);

        // 6. Risma — kedaluwarsa: invoice lewat jatuh tempo (kamar 302).
        $r6 = $book($users['risma'], $rooms['302'], $today->copy()->addDays(12), 2, null);
        $i6 = $issue($r6);
        $i6->fill(['due_date' => now()->subMinute()])->save();
        $invoices->expireInvoice($i6->fresh());

        // 7. Afdhal — selesai check-out di kamar 501 (3 malam, 3 hari lalu).
        $r7 = $book($users['afdhal'], $rooms['501'], $today->copy()->subDays(3), 2, 'Airport pickup.');
        $i7 = $issue($r7);
        $pay($r7, $i7, $users['afdhal'], 'success', PaymentMethod::VirtualAccount);
        $reservations->transition($r7->fresh(), ReservationStatus::CheckedIn->value, ['version' => $r7->fresh()->version], $users['viola']);
        $reservations->transition($r7->fresh(), ReservationStatus::CheckedOut->value, ['version' => $r7->fresh()->version], $users['viola']);

        // 8. Kasus sinkronisasi tertunda untuk demo rekonsiliasi (kamar 102):
        //    pembayaran & tagihan sudah PAID, notifikasi ke reservasi belum diproses
        //    sehingga reservasi masih PENDING. Jalankan rekonsiliasi + repair untuk memperbaiki.
        $r8 = $book($users['afdhal'], $rooms['102'], $today->copy()->addDays(15), 1, null);
        $i8 = $issue($r8);
        $pay($r8, $i8, $users['afdhal'], 'success', PaymentMethod::EWallet);

        $p8 = Payment::query()->where('invoice_id', $i8->id)->where('status', PaymentStatus::Paid->value)->first();

        DB::transaction(function () use ($r8): void {
            $locked = Reservation::query()->whereKey($r8->id)->lockForUpdate()->firstOrFail();
            $locked->fill([
                'status' => ReservationStatus::Pending,
                'confirmed_at' => null,
                'version' => $locked->version + 1,
            ])->save();
        });

        app(AuditLogger::class)->log(
            'demo.seeded',
            'Data demo Aruna berhasil dibuat: '.Reservation::query()->count().' reservasi, '.Invoice::query()->count().' tagihan, '.Payment::query()->count().' transaksi.',
            null,
            [
                'pending_sync_reservation' => $r8->code,
                'pending_sync_invoice' => $i8->number,
                'pending_sync_payment' => $p8?->number,
            ],
            'system',
        );

        // Bersihkan log audit dari event seeding yang berisik? Tidak perlu; semua tercatat.
        AuditLog::query()->where('action', 'demo.seeded')->update(['description' => 'Dataset demo Aruna disiapkan untuk pengujian UAS.']);
    }
}
