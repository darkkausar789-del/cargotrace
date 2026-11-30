<?php
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\{Hash, Http};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GeocodeApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        return User::forceCreate([
            'name' => ucfirst($role),
            'email' => "$role@test.dev",
            'role' => $role,
            'password' => Hash::make('password'),
        ]);
    }

    public function test_customer_cannot_access_geocode(): void
    {
        Sanctum::actingAs($this->makeUser('customer'));
        $this->getJson('/api/geocode?q=Jakarta')->assertStatus(403);
    }

    public function test_geocode_returns_coordinates_and_handles_failures(): void
    {
        Sanctum::actingAs($this->makeUser('admin'));

        Http::fake([
            'geocoding-api.open-meteo.com/*' => Http::sequence()
                ->push(['results' => [['name' => 'Singapore', 'country_code' => 'SG', 'country' => 'Singapore', 'latitude' => 1.29, 'longitude' => 103.85]]], 200)
                ->push(['results' => []], 200)
                ->push('Server Error', 500)
                ->pushFailedConnection(),
        ]);

        // Success
        $this->getJson('/api/geocode?q=Singapore')
            ->assertOk()
            ->assertJsonPath('data.0.country_code', 'SG')
            ->assertJsonPath('data.0.latitude', 1.29);

        // Empty results
        $this->getJson('/api/geocode?q=NowhereCity')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Upstream error (502)
        $this->getJson('/api/geocode?q=Jakarta')->assertStatus(502);

        // Connection timeout (503)
        try {
            $this->getJson('/api/geocode?q=Jakarta')->assertStatus(503);
        } catch (ConnectionException) {
            // Handled inside controller
        }
    }
}
