<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/** External API (Open-Meteo Geocoding, no API key). Timeout, error and empty data are handled. */
class GeocodeController extends Controller
{
    public function __invoke(Request $r)
    {
        abort_unless($r->user()->isStaff(), 403, 'This action is unauthorized.');
        $data = $r->validate(['q' => 'required|string|min:2|max:100']);

        try {
            $res = Http::timeout(5)->get('https://geocoding-api.open-meteo.com/v1/search', [
                'name' => $data['q'],
                'count' => 5,
                'language' => 'en',
                'format' => 'json',
            ]);
        } catch (ConnectionException) {
            return response()->json(['message' => 'Geocoding service is unavailable.'], 503);
        }

        if ($res->failed()) {
            return response()->json(['message' => 'Geocoding service returned an error.'], 502);
        }

        $results = collect($res->json('results') ?? [])->map(fn ($item) => [
            'name' => $item['name'] ?? '',
            'country_code' => $item['country_code'] ?? '',
            'country' => $item['country'] ?? '',
            'latitude' => $item['latitude'] ?? null,
            'longitude' => $item['longitude'] ?? null,
        ])->values();

        if ($results->isEmpty()) {
            return response()->json(['data' => [], 'message' => 'No matching locations found.']);
        }

        return response()->json(['data' => $results]);
    }
}
