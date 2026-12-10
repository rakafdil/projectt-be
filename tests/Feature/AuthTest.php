<?php

use App\Models\User;
use Laravel\Sanctum\Sanctum;

test('user can login and receive token', function () {
    $user = User::factory()->create([
        'password' => 'secret123',
    ]);

    $response = $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'secret123',
    ]);

    $response->assertOk();
    expect($response->json('token'))->toBeString()->not->toBeEmpty();
    expect($response->json('user.email'))->toBe($user->email);
});

test('login fails with wrong password', function () {
    $user = User::factory()->create([
        'password' => 'secret123',
    ]);

    $this->postJson('/api/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertStatus(422);
});

test('authenticated user can fetch me and logout', function () {
    $user = User::factory()->create();

    Sanctum::actingAs($user);

    $this->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.email', $user->email);

    $this->postJson('/api/logout')
        ->assertOk()
        ->assertJsonPath('message', 'Logout berhasil.');
});
