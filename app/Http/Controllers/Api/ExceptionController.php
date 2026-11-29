<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Services\ExceptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ExceptionController extends Controller
{
    public function index(Shipment $shipment)
    {
        Gate::authorize('view', $shipment);
        return response()->json(['data' => $shipment->exceptions()->latest('detected_at')->get()]);
    }

    public function store(Request $r, Shipment $shipment, ExceptionService $service)
    {
        Gate::authorize('update', $shipment);
        $d = $r->validate(['type' => ['required', Rule::in(ShipmentException::TYPES)], 'severity' => ['required', Rule::in(ShipmentException::SEVERITIES)], 'description' => 'nullable|string|max:500']);
        return response()->json(['data' => $service->report($shipment, $d, $r->user())], 201);
    }

    public function update(Request $r, ShipmentException $exception, ExceptionService $service)
    {
        Gate::authorize('update', $exception->shipment);
        $d = $r->validate(['status' => ['required', Rule::in(ShipmentException::STATUSES)]]);
        return response()->json(['data' => $service->advance($exception, $d['status'])]);
    }
}
