<?php
namespace Tests\Feature;

use App\Models\{Carrier, Location, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CurrencyShipmentTest extends TestCase
{
    use RefreshDatabase;

    private function setup2(): array
    {
        config(['cargotrace.base_currency' => 'USD', 'cargotrace.rates' => ['USD' => 1, 'EUR' => 0.5]]);
        Location::create(['name' => 'Jakarta', 'country' => 'ID', 'latitude' => -6.1, 'longitude' => 106.8]);
        Location::create(['name' => 'Rotterdam', 'country' => 'NL', 'latitude' => 51.9, 'longitude' => 4.5]);
        Carrier::create(['name' => 'Test Line', 'code' => 'TST']);
        $customer = User::forceCreate(['name' => 'Cust', 'email' => 'c@test.dev', 'role' => 'customer', 'password' => Hash::make('password')]);
        Sanctum::actingAs(User::forceCreate(['name' => 'Ops', 'email' => 'o@test.dev', 'role' => 'operator', 'password' => Hash::make('password')]));
        return ['customer_id' => $customer->id, 'carrier_id' => Carrier::first()->id, 'origin_id' => 1, 'destination_id' => 2, 'cargo_type' => 'Electronics',
            'weight_kg' => 1000, 'volume_m3' => 10, 'expected_departure' => now()->addDay()->toDateTimeString(), 'expected_arrival' => now()->addDays(20)->toDateTimeString()];
    }

    public function test_cargo_value_is_converted_once_and_the_rate_is_stored(): void
    {
        $p = $this->setup2();
        $this->postJson('/api/shipments', $p + ['cargo_value' => 1000, 'currency' => 'EUR'])->assertCreated()
            ->assertJsonPath('data.currency', 'EUR')->assertJsonPath('data.base_currency', 'USD')
            ->assertJsonPath('data.base_value', 2000)->assertJsonPath('data.exchange_rate', 2);
        $this->assertDatabaseHas('shipments', ['currency' => 'EUR', 'base_currency' => 'USD']);
    }

    public function test_changing_the_rates_later_does_not_change_stored_values(): void
    {
        $p = $this->setup2();
        $id = $this->postJson('/api/shipments', $p + ['cargo_value' => 1000, 'currency' => 'EUR'])->json('data.id');
        config(['cargotrace.rates' => ['USD' => 1, 'EUR' => 0.25]]);
        $this->getJson("/api/shipments/$id")->assertOk()->assertJsonPath('data.base_value', 2000)->assertJsonPath('data.exchange_rate', 2);
    }

    public function test_currency_rules(): void
    {
        $p = $this->setup2();
        $this->postJson('/api/shipments', $p + ['cargo_value' => 1000, 'currency' => 'XXX'])->assertStatus(422)->assertJsonValidationErrors(['currency']);
        $this->postJson('/api/shipments', $p + ['currency' => 'EUR'])->assertStatus(422)->assertJsonValidationErrors(['cargo_value']);
        $this->postJson('/api/shipments', $p + ['cargo_value' => 5])->assertStatus(422)->assertJsonValidationErrors(['currency']);
        $this->postJson('/api/shipments', $p)->assertCreated(); // value is optional
    }

    public function test_dashboard_handles_an_empty_database_and_lists_currencies(): void
    {
        config(['cargotrace.base_currency' => 'USD']);
        Sanctum::actingAs(User::forceCreate(['name' => 'Admin', 'email' => 'a@test.dev', 'role' => 'admin', 'password' => Hash::make('password')]));
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('data.avg_delay_hours', 0)->assertJsonPath('data.base_currency', 'USD')
            ->assertJsonPath('data.exception_rate_percent', 0)
            ->assertJsonStructure(['data' => ['cargo_value_base', 'value_by_currency', 'avg_exception_resolution_hours', 'exception_rate_percent']]);
        $this->getJson('/api/currencies')->assertOk()->assertJsonStructure(['base', 'currencies']);
    }
}
