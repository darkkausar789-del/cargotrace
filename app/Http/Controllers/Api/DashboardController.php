<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Carrier;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\UserNotification;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $r)
    {
        $u = $r->user();
        $base = fn () => Shipment::visibleTo($u);
        $late = fn ($q) => $q->whereColumn('estimated_arrival', '>', 'expected_arrival');
        $total = $base()->count();
        $delayed = $late($base())->count();
        $delivered = $base()->where('status', 'DELIVERED')->count();
        $onTime = $base()->where('status', 'DELIVERED')->whereColumn('estimated_arrival', '<=', 'expected_arrival')->count();
        $withExceptions = $base()->whereHas('exceptions')->count();

        $avgDelay = $late($base())->get(['expected_arrival', 'estimated_arrival'])
            ->avg(fn ($s) => ($s->estimated_arrival->getTimestamp() - $s->expected_arrival->getTimestamp()) / 3600);
        $avgResolve = ShipmentException::where('status', 'RESOLVED')->whereNotNull('resolved_at')->whereIn('shipment_id', $base()->select('id'))
            ->get(['detected_at', 'resolved_at'])
            ->avg(fn ($x) => ($x->resolved_at->getTimestamp() - $x->detected_at->getTimestamp()) / 3600);

        return response()->json(['data' => [
            'total_shipments' => $total,
            'in_transit' => $base()->where('status', 'IN_TRANSIT')->count(),
            'delivered' => $delivered,
            'delayed' => $delayed,
            'open_exceptions' => ShipmentException::where('status', '!=', 'RESOLVED')->whereIn('shipment_id', $base()->select('id'))->count(),
            'delay_rate_percent' => $total ? round(100 * $delayed / $total, 1) : 0,
            'exception_rate_percent' => $total ? round(100 * $withExceptions / $total, 1) : 0,
            'on_time_delivery_percent' => $delivered ? round(100 * $onTime / $delivered, 1) : 0,
            'avg_delay_hours' => round($avgDelay ?? 0, 1),
            'avg_exception_resolution_hours' => round($avgResolve ?? 0, 1),
            'base_currency' => config('cargotrace.base_currency'),
            'cargo_value_base' => round((float) $base()->sum('base_value'), 2),
            'value_by_currency' => $base()->whereNotNull('currency')
                ->selectRaw('currency, count(*) as shipments, sum(cargo_value) as original_total, sum(base_value) as base_total')->groupBy('currency')->get(),
            'by_status' => $base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'exceptions_by_type' => ShipmentException::whereIn('shipment_id', $base()->select('id'))->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
            'by_carrier' => Carrier::withCount([
                'shipments as total' => fn ($q) => $q->visibleTo($u),
                'shipments as delayed' => fn ($q) => $late($q->visibleTo($u)),
            ])->get(['id', 'name']),
        ]]);
    }

    public function audit(Request $r)
    {
        abort_unless($r->user()->isAdmin(), 403, 'This action is unauthorized.');
        return AuditLog::with('user:id,name')->latest()->paginate(25);
    }

    public function notifications(Request $r)
    {
        return response()->json(['data' => UserNotification::where('user_id', $r->user()->id)->latest()->limit(50)->get()]);
    }

    public function readNotifications(Request $r)
    {
        UserNotification::where('user_id', $r->user()->id)->whereNull('read_at')->update(['read_at' => now()]);
        return response()->json(['message' => 'ok']);
    }
}
