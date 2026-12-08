<?php
namespace Database\Seeders;

use App\Models\{Carrier, Location, Shipment, ShipmentException, User, UserNotification};
use App\Services\CurrencyService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Global demo data (all synthetic): four sea lanes between Asia, Europe, North America and Oceania.
 * Positions follow approximate lane waypoints [lat, lng]; each lane lists, per port, the way out to open sea.
 * Cargo values use several currencies and are converted once, with the rate stored on the shipment.
 */
class DatabaseSeeder extends Seeder
{
    private const LANES = [
        'asia-europe' => [
            'a' => ['Jakarta' => [[1.26, 103.8], [2.5, 101.3]], 'Singapore' => [[2.5, 101.3]], 'Port Klang' => [],
                'Shanghai' => [[22, 118.5], [1.26, 103.8], [2.5, 101.3]], 'Busan' => [[30, 124], [22, 118.5], [1.26, 103.8], [2.5, 101.3]]],
            'mid' => [[5.8, 96], [6.5, 88], [6.9, 79.8], [12.6, 45], [20.5, 38.5], [29.9, 32.6], [31.3, 32.3], [35.8, 14.5], [35.95, -5.6], [48.4, -5.3]],
            'b' => ['Rotterdam' => [[52, 3.5], [51, 1.5], [50, -2]], 'Hamburg' => [[54, 7], [53, 3], [51, 1.5], [50, -2]], 'Antwerp' => [[51.4, 3.4], [51, 1.5], [50, -2]]],
        ],
        'europe-nae' => [
            'a' => ['Rotterdam' => [[52, 3.5], [51, 1.5], [50, -3]], 'Hamburg' => [[54, 7], [53, 3], [51, 1.5], [50, -3]], 'Antwerp' => [[51.4, 3.4], [51, 1.5], [50, -3]]],
            'mid' => [[49, -10], [47, -30], [42, -55]],
            'b' => ['New York' => [[40.3, -72.5]]],
        ],
        'seasia-oceania' => [
            'a' => ['Jakarta' => [[-5.8, 110], [-6.5, 113.5], [-7.4, 115]],
                'Singapore' => [[0, 106], [-3, 108.2], [-5.8, 110], [-6.5, 113.5], [-7.4, 115]],
                'Port Klang' => [[1.26, 103.8], [0, 106], [-3, 108.2], [-5.8, 110], [-6.5, 113.5], [-7.4, 115]]],
            'mid' => [[-8.6, 115.7], [-11.5, 127], [-10.6, 142.2], [-19, 150.5], [-28, 154.5]],
            'b' => ['Sydney' => [], 'Melbourne' => [[-38.6, 144.9], [-38.5, 149], [-34, 152.5]]],
        ],
        'eastasia-uswest' => [
            'a' => ['Shanghai' => [[30.5, 127.5], [31, 131.5], [31.5, 135], [32.5, 142]], 'Busan' => [[34, 129.3], [30.5, 131.5], [31.5, 135], [32.5, 142]]],
            'mid' => [[38, 162], [42, -175], [40, -155], [36, -135]],
            'b' => ['Los Angeles' => []],
        ],
    ];

    public function run(): void
    {
        mt_srand(7);
        foreach ([['Admin Kausar', 'admin@cargotrace.test', 'admin'], ['Operator Budi', 'ops@cargotrace.test', 'operator'],
            ['Andi (PT Maju Jaya)', 'andi@customer.test', 'customer'], ['Sari (CV Lestari)', 'sari@customer.test', 'customer']] as [$n, $e, $r]) {
            User::forceCreate(['name' => $n, 'email' => $e, 'role' => $r, 'password' => Hash::make('password')]);
        }
        // Order matters for the Postman collection: Singapore = id 2, Rotterdam = id 6.
        foreach ([['Jakarta', 'ID', -6.1, 106.8], ['Singapore', 'SG', 1.26, 103.8], ['Port Klang', 'MY', 3.0, 101.4], ['Shanghai', 'CN', 31.2, 121.5],
            ['Busan', 'KR', 35.1, 129.0], ['Rotterdam', 'NL', 51.9, 4.5], ['Hamburg', 'DE', 53.5, 9.9], ['Antwerp', 'BE', 51.3, 4.3],
            ['New York', 'US', 40.7, -74.0], ['Los Angeles', 'US', 33.7, -118.2], ['Sydney', 'AU', -33.9, 151.2], ['Melbourne', 'AU', -37.8, 145.0]] as [$n, $c, $la, $lo]) {
            Location::create(['name' => $n, 'country' => $c, 'latitude' => $la, 'longitude' => $lo]);
        }
        foreach ([['Garuda Ocean Freight', 'GOF'], ['Malacca Express', 'MEX'], ['Nordic Bridge Line', 'NBL']] as [$n, $c]) {
            Carrier::create(['name' => $n, 'code' => $c]);
        }

        $currency = app(CurrencyService::class);
        $codes = $currency->supported();
        $ops = User::where('role', 'operator')->first();
        $customers = User::where('role', 'customer')->pluck('id')->all();
        $locs = Location::all()->keyBy('name');
        $cargo = ['Electronics', 'Textiles', 'Furniture', 'Machinery', 'Auto parts', 'Frozen food', 'Medical supplies'];
        $delays = [-6, -4, -2, 0, 0, 0, 0, 2, 5, 8, 14, 20, 30, 40];

        for ($i = 0; $i < 36; $i++) {
            $r = mt_rand(0, 99);
            $lane = self::LANES[$r < 40 ? 'asia-europe' : ($r < 60 ? 'europe-nae' : ($r < 80 ? 'seasia-oceania' : 'eastasia-uswest'))];
            $forward = mt_rand(0, 1) === 1;
            $o = $locs[array_rand($lane[$forward ? 'a' : 'b'])];
            $d = $locs[array_rand($lane[$forward ? 'b' : 'a'])];
            $path = $this->buildPath($lane, $o, $d, $forward);

            $st = $i < 8 ? 3 : mt_rand(0, 4);
            $dur = max(72, (int) round(self::km($path) / 41)); // hours at about 22 knots
            $dly = $delays[array_rand($delays)];
            $dep = match (true) {
                $st < 2 => now()->addDays(mt_rand(1, 6)),
                $st === 2 => now()->subHours(3),
                $st === 3 => now()->subHours((int) ($dur * (0.25 + mt_rand(0, 50) / 100))),
                default => now()->subHours($dur + abs($dly) + 24 + mt_rand(0, 120)),
            };
            $pos = fn (float $f) => self::pointAt($path, $f);
            $frac = fn ($t) => min(0.97, max(0, ($t->getTimestamp() - $dep->getTimestamp()) / 3600 / $dur));
            $origin = ['lat' => $o->latitude, 'lng' => $o->longitude];

            $cur = $codes[array_rand($codes)];
            $amount = round(mt_rand(20000, 400000) * config('cargotrace.rates')[$cur], 2); // value in the shipment's own currency
            [$baseValue, $rate] = $currency->convert($amount, $cur);

            $s = new Shipment(['customer_id' => $customers[$i % 2], 'carrier_id' => 1 + $i % 3, 'origin_id' => $o->id, 'destination_id' => $d->id,
                'cargo_type' => $cargo[$i % 7], 'weight_kg' => mt_rand(4000, 24000), 'volume_m3' => mt_rand(20, 70), 'cargo_value' => $amount, 'currency' => $cur,
                'expected_departure' => $dep, 'expected_arrival' => $dep->copy()->addHours($dur), 'estimated_arrival' => $dep->copy()->addHours($dur + $dly)]);
            $s->forceFill(['shipment_number' => sprintf('CT-26-%05d', $i + 1), 'status' => Shipment::FLOW[$st],
                'base_value' => $baseValue, 'base_currency' => $currency->base(), 'exchange_rate' => $rate, 'rate_at' => now()])->save();
            $s->items()->create(['description' => $s->cargo_type.' lot', 'quantity' => mt_rand(10, 200), 'weight_kg' => $s->weight_kg]);

            $ev = fn ($type, $when, $p, $desc, $loc = null) => $s->events()->create(['event_type' => $type, 'occurred_at' => $when, 'location_id' => $loc?->id,
                'latitude' => $p['lat'], 'longitude' => $p['lng'], 'description' => $desc, 'created_by' => $ops->id]);

            $ev('CREATED', $st < 2 ? now()->subHours($st ? 20 : 10) : $dep->copy()->subHours(96), $origin, 'Shipment created', $o);
            if ($st >= 1) $ev('BOOKED', $st === 1 ? now()->subHours(6) : $dep->copy()->subHours(48), $origin, 'Booked', $o);
            if ($st >= 2) $ev('PICKED_UP', $st === 2 ? now()->subHours(3) : $dep, $origin, 'Cargo picked up', $o);
            if ($st >= 3) {
                $ev('IN_TRANSIT', $dep->copy()->addHours(4), $pos(0.01), 'Departed origin port');
                $end = $st === 4 ? $s->estimated_arrival : now()->subHours(2);
                for ($k = 1; $k <= 3; $k++) {
                    $t = $dep->copy()->addHours(4)->addSeconds((int) (($end->getTimestamp() - $dep->getTimestamp() - 4 * 3600) * $k / 4));
                    $ev('UPDATE', $t, $pos($frac($t)), 'Position update at sea');
                }
            }
            if ($st === 4) $ev('DELIVERED', $s->estimated_arrival, ['lat' => $d->latitude, 'lng' => $d->longitude], 'Delivered', $d);

            if (in_array($st, [2, 3], true) && ($i < 10 || mt_rand(0, 99) < 45)) {
                $x = new ShipmentException(['type' => ShipmentException::TYPES[mt_rand(0, 5)], 'severity' => ShipmentException::SEVERITIES[mt_rand(0, 2)], 'description' => 'Reported by operator']);
                $x->forceFill(['shipment_id' => $s->id, 'status' => mt_rand(0, 1) ? 'OPEN' : 'INVESTIGATING', 'detected_at' => now()->subHour(), 'reported_by' => $ops->id])->save();
                $ev('EXCEPTION', now()->subHour(), $st === 3 ? $pos($frac(now())) : $origin, "{$x->type} ({$x->severity})");
            }
            if ($st === 4 && mt_rand(0, 99) < 50) {
                $found = $dep->copy()->addHours((int) ($dur * 0.6));
                $x = new ShipmentException(['type' => ShipmentException::TYPES[mt_rand(0, 5)], 'severity' => ShipmentException::SEVERITIES[mt_rand(0, 2)], 'description' => 'Resolved before delivery']);
                $x->forceFill(['shipment_id' => $s->id, 'status' => 'RESOLVED', 'detected_at' => $found, 'resolved_at' => $found->copy()->addHours(mt_rand(6, 60)), 'reported_by' => $ops->id])->save();
                $ev('EXCEPTION', $found, $pos(0.6), "{$x->type} ({$x->severity})");
            }
        }

        $demo = Shipment::where('shipment_number', 'CT-26-00001')->first();
        UserNotification::create(['user_id' => $customers[0], 'shipment_id' => $demo->id, 'message' => "{$demo->shipment_number}: in transit"]);
    }

    /** Origin, the way out of the origin port, the open-sea lane, the way into the destination port, destination. */
    private function buildPath(array $lane, Location $o, Location $d, bool $forward): array
    {
        $from = $lane[$forward ? 'a' : 'b'][$o->name];
        $to = $lane[$forward ? 'b' : 'a'][$d->name];
        $mid = $forward ? $lane['mid'] : array_reverse($lane['mid']);
        $p = array_merge([[$o->latitude, $o->longitude]], $from, $mid, array_reverse($to), [[$d->latitude, $d->longitude]]);
        for ($i = 1; $i < count($p); $i++) { // make longitudes continuous across the antimeridian (Pacific lane)
            while ($p[$i][1] - $p[$i - 1][1] > 180) $p[$i][1] -= 360;
            while ($p[$i][1] - $p[$i - 1][1] < -180) $p[$i][1] += 360;
        }
        return $p;
    }

    private static function km(array $p): float
    {
        $total = 0;
        $r = M_PI / 180;
        for ($i = 0; $i < count($p) - 1; $i++) {
            $dl = ($p[$i + 1][0] - $p[$i][0]) * $r;
            $dn = ($p[$i + 1][1] - $p[$i][1]) * $r;
            $x = sin($dl / 2) ** 2 + cos($p[$i][0] * $r) * cos($p[$i + 1][0] * $r) * sin($dn / 2) ** 2;
            $total += 12742 * asin(sqrt($x));
        }
        return $total;
    }

    /** Point at fraction $f (0..1) along the path, longitude normalised to -180..180. */
    private static function pointAt(array $p, float $f): array
    {
        $len = [];
        $total = 0;
        for ($i = 0; $i < count($p) - 1; $i++) {
            $dl = $p[$i + 1][0] - $p[$i][0];
            $dn = ($p[$i + 1][1] - $p[$i][1]) * cos(deg2rad(($p[$i][0] + $p[$i + 1][0]) / 2));
            $len[$i] = sqrt($dl * $dl + $dn * $dn);
            $total += $len[$i];
        }
        $t = $f * $total;
        foreach ($len as $i => $l) {
            if ($t <= $l || $i === count($len) - 1) {
                $k = $l > 0 ? min(1, $t / $l) : 0;
                $lng = $p[$i][1] + ($p[$i + 1][1] - $p[$i][1]) * $k;
                while ($lng > 180) $lng -= 360;
                while ($lng < -180) $lng += 360;
                return ['lat' => $p[$i][0] + ($p[$i + 1][0] - $p[$i][0]) * $k, 'lng' => $lng];
            }
            $t -= $l;
        }
        return ['lat' => $p[0][0], 'lng' => $p[0][1]];
    }
}
