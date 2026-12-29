<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RoomStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRoomRequest;
use App\Http\Requests\UpdateRoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RoomController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->pageParams(50, 100);

        $rooms = Room::query()
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('type'), fn ($query) => $query->where('type', $request->string('type')->toString()))
            ->when($request->filled('search'), fn ($query) => $query->search($request->string('search')->toString()))
            ->when($request->boolean('bookable'), fn ($query) => $query->bookable())
            ->orderBy('floor')
            ->orderBy('number')
            ->paginate($page['per_page'], ['*'], 'page', $page['page']);

        return $this->paginated(RoomResource::collection($rooms), 'Daftar kamar.');
    }

    public function show(Room $room): JsonResponse
    {
        return $this->respond(new RoomResource($room), 'Detail kamar.');
    }

    public function store(StoreRoomRequest $request): JsonResponse
    {
        Gate::authorize('create', Room::class);

        $room = Room::query()->create($request->validated());

        $this->audit->log('room.created', "Kamar {$room->number} ({$room->name}) ditambahkan.", $room, ['rate_per_night' => $room->rate_per_night]);

        return $this->respond(new RoomResource($room), 'Kamar berhasil ditambahkan.', 201);
    }

    public function update(UpdateRoomRequest $request, Room $room): JsonResponse
    {
        Gate::authorize('update', $room);

        $data = $request->validated();
        $before = $room->only(['number', 'name', 'type', 'capacity', 'rate_per_night', 'status', 'floor']);

        $room->fill($data)->save();

        $this->audit->log(
            'room.updated',
            "Kamar {$room->number} diperbarui.",
            $room,
            ['before' => $before, 'after' => $room->only(array_keys($before))],
        );

        return $this->respond(new RoomResource($room->fresh()), 'Kamar berhasil diperbarui.');
    }

    public function destroy(Room $room): JsonResponse
    {
        Gate::authorize('delete', $room);

        $hasActiveReservation = Reservation::query()
            ->where('room_id', $room->id)
            ->active()
            ->exists();

        if ($hasActiveReservation) {
            throw ApiException::conflict(
                'ROOM_IN_USE',
                "Kamar {$room->number} masih memiliki reservasi aktif. Selesaikan atau batalkan reservasi terlebih dahulu.",
                ['room_id' => $room->id, 'room_number' => $room->number],
            );
        }

        $hasHistory = Reservation::query()->where('room_id', $room->id)->exists();

        if ($hasHistory) {
            $room->fill(['status' => RoomStatus::Inactive])->save();
            $this->audit->log('room.deactivated', "Kamar {$room->number} dinonaktifkan karena memiliki riwayat reservasi.", $room);

            return $this->respond(new RoomResource($room), 'Kamar memiliki riwayat reservasi sehingga dinonaktifkan (tidak dihapus).');
        }

        $number = $room->number;
        $room->delete();
        $this->audit->log('room.deleted', "Kamar {$number} dihapus.", null, ['number' => $number]);

        return $this->respond(null, "Kamar {$number} berhasil dihapus.");
    }
}
