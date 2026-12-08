<?php
namespace Tests\Feature;

use App\Models\Shipment;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_data_is_consistent_and_global(): void
    {
        $this->seed();
        $this->assertSame(36, Shipment::count());
        $this->assertSame(0, Shipment::whereColumn('origin_id', 'destination_id')->count());
        $this->assertSame(0, Shipment::whereNull('base_value')->count());
        $this->assertGreaterThan(2, Shipment::distinct()->count('currency'));
        $this->assertGreaterThanOrEqual(3, Shipment::with('destination')->get()->pluck('destination.country')->unique()->count());
        $this->assertSame(1, UserNotification::count());
    }
}
