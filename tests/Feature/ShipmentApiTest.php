<?php
namespace Tests\Feature;

use App\Models\{Carrier, Location, User, UserNotification};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Hash, Http};
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShipmentApiTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, ?string $email = null): User
    {
        return User::forceCreate(['name' => ucfirst($role), 'email' => $email ?? "$role@test.dev", 'role' => $role, 'password' => Hash::make('password')]);
    }

    private function refs(): void
    {
        Location::create(['name' => 'Jakarta', 'country' => 'ID', 'latitude' => -6.1, 'longitude' => 106.8]);
        Location::create(['name' => 'Rotterdam', 'country' => 'NL', 'latitude' => 51.9, 'longitude' => 4.5]);
        Carrier::create(['name' => 'Test Line', 'code' => 'TST']);
    }

    private function payload(User $customer): array
    {
        return ['customer_id' => $customer->id, 'carrier_id' => Carrier::first()->id, 'origin_id' => Location::orderBy('id')->first()->id,
            'destination_id' => Location::orderByDesc('id')->first()->id, 'cargo_type' => 'Electronics', 'weight_kg' => 1200, 'volume_m3' => 14,
            'expected_departure' => now()->addDay()->toDateTimeString(), 'expected_arrival' => now()->addDays(14)->toDateTimeString(),
            'items' => [['description' => 'Laptops', 'quantity' => 100, 'weight_kg' => 1200]]];
    }

    private function createShipment(User $customer): int
    {
        Sanctum::actingAs($this->user('operator', 'creator@test.dev'));
        return $this->postJson('/api/shipments', $this->payload($customer))->assertCreated()->json('data.id');
    }

    private function track(int $id, string $type, array $extra = [])
    {
        return $this->postJson("/api/shipments/$id/tracking", array_merge(['event_type' => $type, 'occurred_at' => now()->toDateTimeString(), 'location_id' => 1], $extra));
    }

    public function test_login_valid_and_invalid(): void
    {
        $this->user('customer');
        $this->postJson('/api/login', ['email' => 'customer@test.dev', 'password' => 'password'])->assertOk()->assertJsonStructure(['token']);
        $this->postJson('/api/login', ['email' => 'customer@test.dev', 'password' => 'wrong'])->assertStatus(422);
    }

    public function test_guest_cannot_access_api(): void
    {
        $this->getJson('/api/shipments')->assertStatus(401);
        $this->getJson('/api/dashboard')->assertStatus(401);
    }

    public function test_customer_cannot_create_shipment(): void
    {
        $this->refs();
        $c = $this->user('customer');
        Sanctum::actingAs($c);
        $this->postJson('/api/shipments', $this->payload($c))->assertStatus(403);
    }

    public function test_operator_creates_shipment_and_validation_fails_on_bad_input(): void
    {
        $this->refs();
        $c = $this->user('customer');
        $id = $this->createShipment($c);
        $this->assertDatabaseHas('shipments', ['id' => $id, 'status' => 'CREATED']);
        $this->assertDatabaseHas('tracking_events', ['shipment_id' => $id, 'event_type' => 'CREATED']);
        $bad = $this->payload($c);
        $bad['destination_id'] = $bad['origin_id'];
        $bad['weight_kg'] = 0;
        $this->postJson('/api/shipments', $bad)->assertStatus(422)->assertJsonValidationErrors(['destination_id', 'weight_kg']);
    }

    public function test_customer_only_sees_own_shipments(): void
    {
        $this->refs();
        $owner = $this->user('customer', 'owner@test.dev');
        $other = $this->user('customer', 'other@test.dev');
        $id = $this->createShipment($owner);
        Sanctum::actingAs($other);
        $this->getJson("/api/shipments/$id")->assertStatus(403);
        $this->getJson('/api/shipments')->assertOk()->assertJsonCount(0, 'data');
        Sanctum::actingAs($owner);
        $this->getJson("/api/shipments/$id")->assertOk();
        $this->getJson('/api/shipments')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_customer_cannot_add_tracking_event(): void
    {
        $this->refs();
        $c = $this->user('customer');
        $id = $this->createShipment($c);
        Sanctum::actingAs($c);
        $this->track($id, 'BOOKED')->assertStatus(403);
    }

    public function test_invalid_status_transition_is_rejected(): void
    {
        $this->refs();
        $id = $this->createShipment($this->user('customer'));
        $this->track($id, 'DELIVERED')->assertStatus(422)->assertJsonValidationErrors(['event_type']);
        $this->assertDatabaseHas('shipments', ['id' => $id, 'status' => 'CREATED']);
    }

    public function test_full_lifecycle_and_terminal_state(): void
    {
        $this->refs();
        $id = $this->createShipment($this->user('customer'));
        foreach (['BOOKED', 'PICKED_UP', 'IN_TRANSIT', 'DELIVERED'] as $s) {
            $this->track($id, $s)->assertCreated();
        }
        $this->assertDatabaseHas('shipments', ['id' => $id, 'status' => 'DELIVERED']);
        $this->track($id, 'BOOKED')->assertStatus(422);
        $this->track($id, 'UPDATE')->assertStatus(422);
    }

    public function test_tracking_timestamp_cannot_go_backwards(): void
    {
        $this->refs();
        $id = $this->createShipment($this->user('customer'));
        $this->track($id, 'BOOKED', ['occurred_at' => now()->subDay()->toDateTimeString()])->assertStatus(422)->assertJsonValidationErrors(['occurred_at']);
    }

    public function test_delayed_shipment_is_flagged_after_eta_update(): void
    {
        $this->refs();
        $id = $this->createShipment($this->user('customer'));
        $this->patchJson("/api/shipments/$id", ['estimated_arrival' => now()->addDays(16)->toDateTimeString()])->assertOk();
        $this->getJson("/api/shipments/$id")->assertJsonPath('data.delay.delayed', true)->assertJsonPath('data.delay.level', 'HIGH');
    }

    public function test_exception_status_only_moves_forward(): void
    {
        $this->refs();
        $customer = $this->user('customer');
        $id = $this->createShipment($customer);
        $x = $this->postJson("/api/shipments/$id/exceptions", ['type' => 'CUSTOMS_HOLD', 'severity' => 'HIGH'])->assertCreated()->json('data.id');
        $this->patchJson("/api/exceptions/$x", ['status' => 'RESOLVED'])->assertOk();
        $this->patchJson("/api/exceptions/$x", ['status' => 'OPEN'])->assertStatus(422);
        $messages = UserNotification::where('user_id', $customer->id)->where('shipment_id', $id)->pluck('message');
        $this->assertTrue($messages->contains(fn ($m) => str_contains($m, 'exception CUSTOMS HOLD is now RESOLVED')));
        $this->assertFalse($messages->contains(fn ($m) => str_contains($m, '_')));
    }

    public function test_only_admin_can_create_carrier_and_delete_shipment(): void
    {
        $this->refs();
        $id = $this->createShipment($this->user('customer'));
        $this->postJson('/api/carriers', ['name' => 'X', 'code' => 'X'])->assertStatus(403);
        $this->deleteJson("/api/shipments/$id")->assertStatus(403);
        Sanctum::actingAs($this->user('admin'));
        $this->postJson('/api/carriers', ['name' => 'New Line', 'code' => 'NEW'])->assertCreated();
        $this->deleteJson("/api/shipments/$id")->assertNoContent();
    }

    public function test_weather_service_failure_is_handled(): void
    {
        $this->refs();
        $id = $this->createShipment($this->user('customer'));
        Http::fake(['*' => Http::response([], 500)]);
        $this->getJson("/api/shipments/$id/weather")->assertStatus(502);
    }

    public function test_filter_values_are_validated(): void
    {
        $this->refs();
        Sanctum::actingAs($this->user('operator'));

        $this->getJson('/api/shipments?q[]=x')->assertStatus(422)->assertJsonValidationErrors(['q']);
        $this->getJson('/api/shipments?date_from=abc')->assertStatus(422)->assertJsonValidationErrors(['date_from']);
        $this->getJson('/api/shipments?carrier_id=abc')->assertStatus(422)->assertJsonValidationErrors(['carrier_id']);
        $this->getJson('/api/shipments?origin_id=999')->assertStatus(422)->assertJsonValidationErrors(['origin_id']);
    }

    public function test_dashboard_reports_exception_rate(): void
    {
        $this->refs();
        $id = $this->createShipment($this->user('customer'));
        $this->postJson("/api/shipments/$id/exceptions", ['type' => 'CUSTOMS_HOLD', 'severity' => 'HIGH'])->assertCreated();

        $data = $this->getJson('/api/dashboard')->assertOk()->json('data');
        $this->assertEquals(100.0, $data['exception_rate_percent']);
    }
}
