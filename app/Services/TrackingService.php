<?php
namespace App\Services;

use App\Models\Location;
use App\Models\Shipment;
use App\Models\TrackingEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TrackingService
{
    public function __construct(private ShipmentService $shipments, private ActivityService $activity) {}

    /** Events are append-only history. event_type is a status change or UPDATE (position only). */
    public function add(Shipment $s, array $d, User $actor): TrackingEvent
    {
        $at = Carbon::parse($d['occurred_at']);
        $last = $s->events()->latest('occurred_at')->latest('id')->first();
        if ($s->status === 'DELIVERED') {
            throw ValidationException::withMessages(['event_type' => ['Shipment is DELIVERED (terminal). No further events are allowed.']]);
        }
        if ($d['event_type'] === 'UPDATE' && array_search($s->status, Shipment::FLOW, true) < 2) {
            throw ValidationException::withMessages(['event_type' => ['Position updates require status PICKED_UP or later.']]);
        }
        if ($last && $at->lt($last->occurred_at)) {
            throw ValidationException::withMessages(['occurred_at' => ['Timestamp cannot be earlier than the latest event.']]);
        }
        if ($at->gt(now()->addHour())) {
            throw ValidationException::withMessages(['occurred_at' => ['Timestamp cannot be in the future.']]);
        }

        return DB::transaction(function () use ($s, $d, $actor, $at) {
            if ($d['event_type'] !== 'UPDATE') {
                $this->shipments->transition($s, $d['event_type']);
            }
            if (! empty($d['estimated_arrival'])) {
                $s->forceFill(['estimated_arrival' => $d['estimated_arrival']])->save();
            }
            $loc = isset($d['location_id']) ? Location::find($d['location_id']) : null;
            $e = $s->events()->create(['event_type' => $d['event_type'], 'occurred_at' => $at, 'location_id' => $loc?->id,
                'latitude' => $d['latitude'] ?? $loc?->latitude, 'longitude' => $d['longitude'] ?? $loc?->longitude,
                'description' => $d['description'] ?? null, 'created_by' => $actor->id]);
            $this->activity->notifyCustomer($s, str_replace('_', ' ', $d['event_type']).($loc ? " at {$loc->name}" : ''));
            $this->activity->log('tracking.created', 'shipment', $s->id, $d['event_type']);
            return $e;
        });
    }
}
