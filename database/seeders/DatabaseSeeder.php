<?php
namespace Database\Seeders;

use App\Models\{Carrier, Location, Shipment, ShipmentException, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Group A scenario: Southeast Asia -> Europe, delay threshold 12 h, main exception CUSTOMS_HOLD, KPI on-time delivery rate.
 * All data is synthetic. Positions follow a realistic sea lane (Malacca/Singapore - Colombo - Red Sea - Suez - Mediterranean - Gibraltar - North Sea).
 */
class DatabaseSeeder extends Seeder
{
    private const SEA = ['Jakarta', 'Singapore', 'Port Klang', 'Laem Chabang', 'Ho Chi Minh City'];
    private const EU = ['Rotterdam', 'Hamburg', 'Antwerp', 'Felixstowe', 'Le Havre'];
    private const VIA_SINGAPORE = ['Jakarta', 'Laem Chabang', 'Ho Chi Minh City'];
    private const SEA_LANE = [[6.9, 79.8], [12.6, 45.0], [20.5, 38.5], [29.9, 32.6], [31.3, 32.3], [35.8, 14.5], [35.95, -5.6], [48.4, -5.3]];

    public function run(): void
    {
        mt_srand(7);
        foreach ([['Admin Dewi', 'admin@cargotrace.test', 'admin'], ['Operator Budi', 'ops@cargotrace.test', 'operator'],
            ['Andi (PT Maju Jaya)', 'andi@customer.test', 'customer'], ['Sari (CV Lestari)', 'sari@customer.test', 'customer']] as [$n, $e, $r]) {
            User::forceCreate(['name' => $n, 'email' => $e, 'role' => $r, 'password' => Hash::make('password')]);
        }
        foreach ([['Jakarta', 'ID', -6.1, 106.8], ['Singapore', 'SG', 1.26, 103.8], ['Port Klang', 'MY', 3.0, 101.4], ['Laem Chabang', 'TH', 13.08, 100.88],
            ['Ho Chi Minh City', 'VN', 10.78, 106.7], ['Rotterdam', 'NL', 51.9, 4.5], ['Hamburg', 'DE', 53.5, 9.9], ['Antwerp', 'BE', 51.3, 4.3],
            ['Felixstowe', 'GB', 51.96, 1.35], ['Le Havre', 'FR', 49.5, 0.1]] as [$n, $c, $la, $lo]) {
            Location::create(['name' => $n, 'country' => $c, 'latitude' => $la, 'longitude' => $lo]);
        }
        foreach ([['Garuda Ocean Freight', 'GOF'], ['Malacca Express', 'MEX'], ['Nordic Bridge Line', 'NBL']] as [$n, $c]) {
            Carrier::create(['name' => $n, 'code' => $c]);
        }

        $ops = User::where('role', 'operator')->first();
        $customers = User::where('role', 'customer')->pluck('id')->all();
        $sea = Location::whereIn('name', self::SEA)->get();
        $eu = Location::whereIn('name', self::EU)->get();
        $cargo = ['Electronics', 'Textiles', 'Furniture', 'Machinery', 'Auto parts', 'Palm oil derivatives', 'Medical supplies'];
        $delays = [-6, -4, -2, 0, 0, 0, 0, 0, 0, 2, 5, 8, 14, 30];
        $exType = fn () => mt_rand(0, 99) < 60 ? 'CUSTOMS_HOLD' : ShipmentException::TYPES[mt_rand(1, 5)];

        for ($i = 0; $i < 30; $i++) {
            $o = $sea->random();
            $d = $eu->random();
            $st = $i < 6 ? 3 : mt_rand(0, 4);
            $dur = mt_rand(600, 840); // hours at sea (about 25 to 35 days)
            $dly = $delays[array_rand($delays)];
            $dep = match (true) {
                $st < 2 => now()->addDays(mt_rand(1, 6)),
                $st === 2 => now()->subHours(3),
                $st === 3 => now()->subHours((int) ($dur * (0.25 + mt_rand(0, 50) / 100))),
                default => now()->subHours($dur + abs($dly) + 24 + mt_rand(0, 120)),
            };

            $path = [[$o->latitude, $o->longitude]];
            if (in_array($o->name, self::VIA_SINGAPORE, true)) $path[] = [1.26, 103.8];
            $path = array_merge($path, self::SEA_LANE, [[$d->latitude, $d->longitude]]);
            $pos = fn (float $f) => self::pointAt($path, $f);
            $frac = fn ($t) => min(0.97, max(0, ($t->getTimestamp() - $dep->getTimestamp()) / 3600 / $dur));
            $origin = ['lat' => $o->latitude, 'lng' => $o->longitude];

            $s = new Shipment(['customer_id' => $customers[$i % 2], 'carrier_id' => 1 + $i % 3, 'origin_id' => $o->id, 'destination_id' => $d->id,
                'cargo_type' => $cargo[$i % 7], 'weight_kg' => mt_rand(4000, 24000), 'volume_m3' => mt_rand(20, 70),
                'expected_departure' => $dep, 'expected_arrival' => $dep->copy()->addHours($dur), 'estimated_arrival' => $dep->copy()->addHours($dur + $dly)]);
            $s->forceFill(['shipment_number' => sprintf('CT-26-%05d', $i + 1), 'status' => Shipment::FLOW[$st]])->save();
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

            if (in_array($st, [2, 3], true) && ($i < 8 || mt_rand(0, 99) < 45)) {
                $x = new ShipmentException(['type' => $exType(), 'severity' => ShipmentException::SEVERITIES[mt_rand(0, 2)], 'description' => 'Reported by operator']);
                $x->forceFill(['shipment_id' => $s->id, 'status' => mt_rand(0, 1) ? 'OPEN' : 'INVESTIGATING', 'detected_at' => now()->subHour(), 'reported_by' => $ops->id])->save();
                $ev('EXCEPTION', now()->subHour(), $st === 3 ? $pos($frac(now())) : $origin, "{$x->type} ({$x->severity})");
            }
            if ($st === 4 && mt_rand(0, 99) < 50) {
                $found = $dep->copy()->addHours((int) ($dur * 0.6));
                $x = new ShipmentException(['type' => $exType(), 'severity' => ShipmentException::SEVERITIES[mt_rand(0, 2)], 'description' => 'Resolved before delivery']);
                $x->forceFill(['shipment_id' => $s->id, 'status' => 'RESOLVED', 'detected_at' => $found, 'resolved_at' => $found->copy()->addHours(mt_rand(6, 60)), 'reported_by' => $ops->id])->save();
                $ev('EXCEPTION', $found, $pos(0.6), "{$x->type} ({$x->severity})");
            }
        }
    }

    /** Point at fraction $f (0..1) along a polyline of [lat, lng] waypoints. */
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
                return ['lat' => $p[$i][0] + ($p[$i + 1][0] - $p[$i][0]) * $k, 'lng' => $p[$i][1] + ($p[$i + 1][1] - $p[$i][1]) * $k];
            }
            $t -= $l;
        }
        return ['lat' => $p[0][0], 'lng' => $p[0][1]];
    }
}
