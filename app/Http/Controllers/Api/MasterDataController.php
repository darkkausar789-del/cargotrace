<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Carrier;
use App\Models\Location;
use App\Services\ActivityService;
use Illuminate\Http\Request;

class MasterDataController extends Controller
{
    public function carriers() { return response()->json(['data' => Carrier::orderBy('name')->get()]); }
    public function locations() { return response()->json(['data' => Location::orderBy('name')->get()]); }

    public function storeCarrier(Request $r, ActivityService $a)
    {
        abort_unless($r->user()->isAdmin(), 403, 'This action is unauthorized.');
        $c = Carrier::create($r->validate(['name' => 'required|string|max:100|unique:carriers', 'code' => 'required|string|max:10|unique:carriers']));
        $a->log('carrier.created', 'carrier', $c->id, $c->name);
        return response()->json(['data' => $c], 201);
    }

    public function storeLocation(Request $r, ActivityService $a)
    {
        abort_unless($r->user()->isAdmin(), 403, 'This action is unauthorized.');
        $l = Location::create($r->validate(['name' => 'required|string|max:100|unique:locations', 'country' => 'required|string|size:2',
            'latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180']));
        $a->log('location.created', 'location', $l->id, $l->name);
        return response()->json(['data' => $l], 201);
    }
}
