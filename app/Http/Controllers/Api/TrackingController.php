<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Services\TrackingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TrackingController extends Controller
{
    public function index(Shipment $shipment)
    {
        Gate::authorize('view', $shipment);
        return response()->json(['data' => $shipment->events()->with('location')->get()]);
    }

    public function store(Request $r, Shipment $shipment, TrackingService $service)
    {
        Gate::authorize('update', $shipment);
        $d = $r->validate([
            'event_type' => 'required|in:BOOKED,PICKED_UP,IN_TRANSIT,DELIVERED,UPDATE',
            'occurred_at' => 'required|date',
            'location_id' => 'nullable|exists:locations,id',
            'latitude' => 'required_without:location_id|nullable|numeric|between:-90,90',
            'longitude' => 'required_without:location_id|nullable|numeric|between:-180,180',
            'description' => 'nullable|string|max:500', 'estimated_arrival' => 'nullable|date',
        ]);
        return response()->json(['data' => $service->add($shipment, $d, $r->user())], 201);
    }
}
