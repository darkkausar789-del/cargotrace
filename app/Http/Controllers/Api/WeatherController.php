<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

/** External API (Open-Meteo, no API key). Timeout, error and empty data are handled. Weather is context only. */
class WeatherController extends Controller
{
    public function __invoke(Shipment $shipment)
    {
        Gate::authorize('view', $shipment);
        $d = $shipment->destination;
        try {
            $res = Http::timeout(5)->get('https://api.open-meteo.com/v1/forecast', [
                'latitude' => $d->latitude, 'longitude' => $d->longitude, 'current_weather' => 'true']);
        } catch (ConnectionException) {
            return response()->json(['message' => 'Weather service is unavailable.'], 503);
        }
        if ($res->failed()) {
            return response()->json(['message' => 'Weather service returned an error.'], 502);
        }
        $w = $res->json('current_weather');
        if (! $w) {
            return response()->json(['data' => null, 'message' => 'No weather data available.']);
        }
        return response()->json(['data' => ['location' => $d->name, 'temperature_c' => $w['temperature'] ?? null, 'windspeed_kmh' => $w['windspeed'] ?? null],
            'note' => 'Context only. Not evidence of a predicted delay.']);
    }
}
