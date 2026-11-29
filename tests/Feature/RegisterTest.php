<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_returns_customer_role_and_token(): void
    {
        $this->postJson('/api/register', ['name' => 'New User', 'email' => 'new@example.com', 'password' => 'password123'])
            ->assertCreated()
            ->assertJsonPath('user.role', 'customer')
            ->assertJsonStructure(['token']);
    }

    public function test_register_cannot_choose_admin_role(): void
    {
        $this->postJson('/api/register', ['name' => 'Evil', 'email' => 'evil@example.com', 'password' => 'password123', 'role' => 'admin'])
            ->assertCreated()
            ->assertJsonPath('user.role', 'customer');
    }
}