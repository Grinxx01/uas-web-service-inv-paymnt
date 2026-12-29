<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

it('logs in through the API and returns a bearer token', function () {
    $user = User::factory()->create([
        'email' => 'tamu@aruna.test',
        'password' => Hash::make('password'),
        'role' => UserRole::Tamu,
    ]);

    $response = $this->postJson('/api/v1/auth/login', [
        'email' => 'tamu@aruna.test',
        'password' => 'password',
        'device_name' => 'pest',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.user.email', 'tamu@aruna.test')
        ->assertJsonPath('data.token_type', 'Bearer');

    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();
    expect($user->tokens()->count())->toBe(1);
});

it('rejects wrong credentials and inactive accounts', function () {
    User::factory()->inactive()->create([
        'email' => 'nonaktif@aruna.test',
        'password' => Hash::make('password'),
    ]);

    $this->postJson('/api/v1/auth/login', [
        'email' => 'tidak-ada@aruna.test',
        'password' => 'password',
    ])->assertStatus(401)->assertJsonPath('error', 'INVALID_CREDENTIALS');

    $this->postJson('/api/v1/auth/login', [
        'email' => 'nonaktif@aruna.test',
        'password' => 'password',
    ])->assertStatus(403)->assertJsonPath('error', 'ACCOUNT_INACTIVE');
});

it('registers a guest account via API and returns profile endpoints', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Tamu Baru',
        'email' => 'baru@aruna.test',
        'phone' => '081234567890',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.user.role', 'tamu')
        ->assertJsonPath('data.user.email', 'baru@aruna.test');

    $token = $response->json('data.token');
    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.email', 'baru@aruna.test');

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
    expect(User::where('email', 'baru@aruna.test')->first()->tokens()->count())->toBe(0);
});

it('protects API routes from guests', function () {
    $this->getJson('/api/v1/dashboard/summary')
        ->assertStatus(401)
        ->assertJsonPath('error', 'UNAUTHENTICATED');

    $this->getJson('/api/v1/reservations')->assertStatus(401);
});

it('logs in through the web session, redirects to the app shell, and logs out', function () {
    $user = User::factory()->create([
        'email' => 'web@aruna.test',
        'password' => Hash::make('password'),
        'role' => UserRole::FrontDesk,
    ]);

    $this->get('/app')->assertRedirect('/login');

    $this->post('/login', [
        'email' => 'web@aruna.test',
        'password' => 'password',
    ])->assertRedirect('/app');

    $this->assertAuthenticatedAs($user);

    $this->get('/app')->assertOk()->assertSee('dashboard.js', false);

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest();
});

it('protects role-restricted cross-system endpoints with 403', function () {
    $this->seed();

    $guest = User::factory()->tamu()->create();
    $frontDesk = User::factory()->frontDesk()->create();

    Sanctum::actingAs($guest);
    $this->getJson('/api/v1/audit-logs')->assertForbidden();
    $this->getJson('/api/v1/integration/clients')->assertForbidden();
    $this->getJson('/api/v1/reconciliation')->assertForbidden();

    Sanctum::actingAs($frontDesk);
    $this->getJson('/api/v1/reconciliation')->assertForbidden();
    $this->postJson('/api/v1/reconciliation', ['repair' => true])->assertForbidden();
});
