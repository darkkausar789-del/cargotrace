<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Services\ActivityService;
use App\Services\ShipmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ShipmentController extends Controller
{
    public function __construct(private ShipmentService $service, private ActivityService $activity) {}

    public function index(Request $r)
    {
        Gate::authorize('viewAny', Shipment::class);
        $r->validate([
            'q' => 'nullable|string|max:100',
            'per_page' => 'integer|min:1|max:100',
            'dir' => 'in:asc,desc',
            'delay' => 'in:delayed,on_time',
            'sort' => 'in:shipment_number,status,expected_arrival,estimated_arrival,created_at',
            'status' => Rule::in(Shipment::FLOW),
            'carrier_id' => 'nullable|integer|exists:carriers,id',
            'origin_id' => 'nullable|integer|exists:locations,id',
            'destination_id' => 'nullable|integer|exists:locations,id',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
        ]);

        return Shipment::query()->visibleTo($r->user())
            ->with(['customer:id,name', 'carrier', 'origin', 'destination', 'latestEvent'])
            ->when($r->q, fn ($q, $v) => $q->where(fn ($w) => $w->where('shipment_number', 'like', "%{$v}%")->orWhere('cargo_type', 'like', "%{$v}%")))
            ->when($r->status, fn ($q, $v) => $q->where('status', $v))
            ->when($r->carrier_id, fn ($q, $v) => $q->where('carrier_id', $v))
            ->when($r->origin_id, fn ($q, $v) => $q->where('origin_id', $v))
            ->when($r->destination_id, fn ($q, $v) => $q->where('destination_id', $v))
            ->when($r->date_from, fn ($q, $v) => $q->whereDate('expected_arrival', '>=', $v))
            ->when($r->date_to, fn ($q, $v) => $q->whereDate('expected_arrival', '<=', $v))
            ->when($r->delay, fn ($q, $v) => $v === 'delayed'
                ? $q->whereColumn('estimated_arrival', '>', 'expected_arrival')
                : $q->whereColumn('estimated_arrival', '<=', 'expected_arrival'))
            ->orderBy($r->input('sort', 'created_at'), $r->input('dir', 'desc'))
            ->paginate($r->integer('per_page', 10))->withQueryString();
    }

    public function store(Request $r)
    {
        Gate::authorize('create', Shipment::class);
        $d = $r->validate([
            'customer_id' => ['required', Rule::exists('users', 'id')->where('role', 'customer')],
            'carrier_id' => 'required|exists:carriers,id',
            'origin_id' => 'required|exists:locations,id',
            'destination_id' => 'required|exists:locations,id|different:origin_id',
            'cargo_type' => 'required|string|max:100',
            'weight_kg' => 'required|numeric|gt:0', 'volume_m3' => 'required|numeric|gt:0',
            'cargo_value' => 'nullable|required_with:currency|numeric|min:0',
            'currency' => ['nullable', 'required_with:cargo_value', Rule::in(array_keys(config('cargotrace.rates')))],
            'expected_departure' => 'required|date', 'expected_arrival' => 'required|date|after:expected_departure',
            'items' => 'sometimes|array', 'items.*.description' => 'required|string|max:200',
            'items.*.quantity' => 'required|integer|min:1', 'items.*.weight_kg' => 'required|numeric|min:0',
        ]);
        return response()->json(['data' => $this->service->create($d, $r->user())->load(['carrier', 'origin', 'destination', 'items'])], 201);
    }

    public function show(Shipment $shipment)
    {
        Gate::authorize('view', $shipment);
        return response()->json(['data' => $shipment->load(['customer:id,name', 'carrier', 'origin', 'destination', 'items', 'events.location', 'exceptions', 'latestEvent'])]);
    }

    /** Status is NOT editable here; it only changes through POST /tracking (validated transitions). */
    public function update(Request $r, Shipment $shipment)
    {
        Gate::authorize('update', $shipment);
        $d = $r->validate(['cargo_type' => 'sometimes|string|max:100', 'weight_kg' => 'sometimes|numeric|gt:0', 'volume_m3' => 'sometimes|numeric|gt:0',
            'expected_arrival' => 'sometimes|date|after:expected_departure', 'estimated_arrival' => 'sometimes|date']);
        $shipment->update($d);
        $this->activity->log('shipment.updated', 'shipment', $shipment->id);
        return response()->json(['data' => $shipment->fresh()]);
    }

    public function destroy(Shipment $shipment)
    {
        Gate::authorize('delete', $shipment);
        $this->activity->log('shipment.deleted', 'shipment', $shipment->id, $shipment->shipment_number);
        $shipment->delete();
        return response()->noContent();
    }
}
