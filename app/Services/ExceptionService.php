<?php
namespace App\Services;

use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExceptionService
{
    public function __construct(private ActivityService $activity) {}

    public function report(Shipment $s, array $d, User $actor): ShipmentException
    {
        if ($s->status === 'DELIVERED') {
            throw ValidationException::withMessages(['type' => ['Cannot report an exception on a delivered shipment.']]);
        }
        return DB::transaction(function () use ($s, $d, $actor) {
            $x = new ShipmentException(Arr::only($d, ['type', 'severity', 'description']));
            $x->forceFill(['shipment_id' => $s->id, 'status' => 'OPEN', 'detected_at' => now(), 'reported_by' => $actor->id])->save();
            $last = $s->latestEvent;
            $s->events()->create(['event_type' => 'EXCEPTION', 'occurred_at' => $last && $last->occurred_at->gt(now()) ? $last->occurred_at : now(),
                'location_id' => $last?->location_id ?? $s->origin_id, 'latitude' => $last?->latitude ?? $s->origin->latitude,
                'longitude' => $last?->longitude ?? $s->origin->longitude, 'description' => "{$x->type} ({$x->severity})", 'created_by' => $actor->id]);
            $this->activity->notifyCustomer($s, 'exception '.str_replace('_', ' ', $x->type)." ({$x->severity})");
            $this->activity->log('exception.created', 'shipment', $s->id, $x->type);
            return $x;
        });
    }

    /** Status can only move forward: OPEN -> INVESTIGATING -> RESOLVED. */
    public function advance(ShipmentException $x, string $to): ShipmentException
    {
        $order = ShipmentException::STATUSES;
        if (array_search($to, $order, true) <= array_search($x->status, $order, true)) {
            throw ValidationException::withMessages(['status' => ['Status can only move forward: OPEN, INVESTIGATING, RESOLVED.']]);
        }
        $x->forceFill(['status' => $to, 'resolved_at' => $to === 'RESOLVED' ? now() : null])->save();
        $this->activity->notifyCustomer($x->shipment, 'exception '.str_replace('_', ' ', $x->type)." is now {$to}");
        $this->activity->log('exception.updated', 'exception', $x->id, $to);
        return $x;
    }
}
