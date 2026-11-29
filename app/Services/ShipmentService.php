<?php
namespace App\Services;

use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentService
{
    public function __construct(private ActivityService $activity, private CurrencyService $currency) {}

    public function create(array $data, User $actor): Shipment
    {
        return DB::transaction(function () use ($data, $actor) {
            $s = new Shipment(Arr::except($data, ['items']));
            $s->estimated_arrival = $data['expected_arrival'];
            if (isset($data['cargo_value'], $data['currency'])) {
                [$base, $rate] = $this->currency->convert((float) $data['cargo_value'], $data['currency']);
                $s->forceFill(['base_value' => $base, 'base_currency' => $this->currency->base(), 'exchange_rate' => $rate, 'rate_at' => now()]);
            }
            $s->forceFill(['shipment_number' => $this->nextNumber(), 'status' => 'CREATED'])->save();
            foreach ($data['items'] ?? [] as $item) {
                $s->items()->create($item);
            }
            $origin = $s->origin;
            $s->events()->create(['event_type' => 'CREATED', 'occurred_at' => now(), 'location_id' => $origin->id,
                'latitude' => $origin->latitude, 'longitude' => $origin->longitude, 'description' => 'Shipment created', 'created_by' => $actor->id]);
            $this->activity->notifyCustomer($s, 'shipment created');
            $this->activity->log('shipment.created', 'shipment', $s->id, $s->shipment_number);
            return $s;
        });
    }

    public function nextNumber(): string
    {
        return sprintf('CT-%s-%05d', now()->format('y'), (Shipment::max('id') ?? 0) + 1);
    }

    /** Only the next status in FLOW is allowed. DELIVERED is terminal. */
    public function transition(Shipment $s, string $to): void
    {
        $next = Shipment::FLOW[array_search($s->status, Shipment::FLOW, true) + 1] ?? null;
        if ($next === null || $to !== $next) {
            throw ValidationException::withMessages(['event_type' => [$next === null
                ? "Shipment is {$s->status} (terminal). No further status changes are allowed."
                : "Invalid transition {$s->status} -> {$to}. The next valid status is {$next}."]]);
        }
        $s->forceFill(['status' => $to])->save();
        $this->activity->log('shipment.status', 'shipment', $s->id, $to);
    }
}
