<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ApiResponse;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $page = $this->pageParams(50, 100);

        $users = User::query()
            ->when($request->filled('role'), fn ($query) => $query->where('role', $request->string('role')->toString()))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $term = '%'.$request->string('search')->toString().'%';
                $query->where(fn ($inner) => $inner->whereLike('name', $term)->orWhereLike('email', $term));
            })
            ->orderByRaw("CASE role WHEN 'tamu' THEN 0 WHEN 'front_desk' THEN 1 WHEN 'admin_reservasi' THEN 2 WHEN 'admin_pembayaran' THEN 3 WHEN 'manajemen' THEN 4 ELSE 5 END")
            ->orderBy('name')
            ->paginate($page['per_page'], ['*'], 'page', $page['page']);

        return $this->paginated(UserResource::collection($users), 'Daftar anggota tim dan pengguna.');
    }
}
