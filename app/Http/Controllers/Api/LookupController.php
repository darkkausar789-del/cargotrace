<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\User;
use Illuminate\Http\Request;

class LookupController extends Controller
{
    /** Customer list for the "new shipment" form. Staff only. */
    public function customers(Request $r)
    {
        abort_unless($r->user()->isStaff(), 403, 'This action is unauthorized.');
        return response()->json(['data' => User::where('role', 'customer')->orderBy('name')->get(['id', 'name'])]);
    }

    /** All exceptions the user may see (customers: only their own shipments). */
    public function exceptions(Request $r)
    {
        return ShipmentException::with('shipment:id,shipment_number')
            ->whereIn('shipment_id', Shipment::visibleTo($r->user())->select('id'))
            ->latest('detected_at')->paginate(15);
    }
}
