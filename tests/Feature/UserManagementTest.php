<?php
namespace Tests\Feature;

use App\Models\{Carrier, Location, Shipment, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email): User
    {
        return User::forceCreate([
            'name' => ucfirst($role),
            'email' => $email,
            'role' => $role,
            'password' => Hash::make('password'),
        ]);
    }

    public function test_non_admin_cannot_manage_users(): void
    {
        $operator = $this->makeUser('operator', 'ops@test.dev');
        $customer = $this->makeUser('customer', 'cust@test.dev');

        foreach ([$operator, $customer] as $actor) {
            Sanctum::actingAs($actor);
            $this->getJson('/api/users')->assertStatus(403);
            $this->postJson('/api/users', [
                'name' => 'New User',
                'email' => 'new@test.dev',
                'password' => 'password123',
                'role' => 'customer',
            ])->assertStatus(403);
        }
    }

    public function test_admin_can_crud_users_and_cannot_demote_or_delete_self(): void
    {
        $admin = $this->makeUser('admin', 'admin@test.dev');
        Sanctum::actingAs($admin);

        // List
        $this->getJson('/api/users')->assertOk()->assertJsonCount(1, 'data');

        // Create
        $created = $this->postJson('/api/users', [
            'name' => 'Operator Two',
            'email' => 'ops2@test.dev',
            'password' => 'password123',
            'role' => 'operator',
        ])->assertCreated()->json('data');

        $this->assertSame('operator', $created['role']);
        $this->assertDatabaseHas('users', ['email' => 'ops2@test.dev', 'role' => 'operator']);

        // Update role
        $this->patchJson("/api/users/{$created['id']}", ['role' => 'customer'])
            ->assertOk()
            ->assertJsonPath('data.role', 'customer');

        // Self-demotion & self-deletion blocked
        $this->patchJson("/api/users/{$admin->id}", ['role' => 'customer'])->assertStatus(422);
        $this->deleteJson("/api/users/{$admin->id}")->assertStatus(422);

        // Delete other user
        $this->deleteJson("/api/users/{$created['id']}")->assertNoContent();
        $this->assertDatabaseMissing('users', ['id' => $created['id']]);
    }

    public function test_admin_cannot_delete_a_user_with_related_records(): void
    {
        $admin = $this->makeUser('admin', 'admin2@test.dev');
        $customer = $this->makeUser('customer', 'cust2@test.dev');
        $carrier = Carrier::create(['name' => 'Line', 'code' => 'LN2']);
        $origin = Location::create(['name' => 'Jakarta', 'country' => 'ID', 'latitude' => -6.1, 'longitude' => 106.8]);
        $destination = Location::create(['name' => 'Rotterdam', 'country' => 'NL', 'latitude' => 51.9, 'longitude' => 4.5]);

        Shipment::forceCreate([
            'shipment_number' => 'CT-26-99999',
            'customer_id' => $customer->id,
            'carrier_id' => $carrier->id,
            'origin_id' => $origin->id,
            'destination_id' => $destination->id,
            'cargo_type' => 'Electronics',
            'weight_kg' => 100,
            'volume_m3' => 1,
            'expected_departure' => now(),
            'expected_arrival' => now()->addDay(),
            'estimated_arrival' => now()->addDay(),
            'status' => 'CREATED',
        ]);

        Sanctum::actingAs($admin);
        $this->deleteJson("/api/users/{$customer->id}")
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors']);
        $this->assertDatabaseHas('users', ['id' => $customer->id]);
    }
}
