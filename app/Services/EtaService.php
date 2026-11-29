<?php
namespace App\Services;

use App\Models\Shipment;

/** Deterministic delay rules: ETA > expected arrival means delayed. 0-low = LOW, low-medium = MEDIUM, above = HIGH. */
class EtaService
{
    public function __construct(private ?float $low = null, private ?float $medium = null) {}

    public function evaluate(Shipment $s): array
    {
        $hours = ($s->estimated_arrival->getTimestamp() - $s->expected_arrival->getTimestamp()) / 3600;
        if ($hours <= 0) {
            return ['delayed' => false, 'level' => 'ON_TIME', 'hours' => 0.0, 'reason' => 'ETA is not later than expected arrival.'];
        }
        $low = $this->low ?? config('cargotrace.delay.low_hours');
        $med = $this->medium ?? config('cargotrace.delay.medium_hours');
        $level = $hours <= $low ? 'LOW' : ($hours <= $med ? 'MEDIUM' : 'HIGH');
        return ['delayed' => true, 'level' => $level, 'hours' => round($hours, 1),
            'reason' => sprintf('ETA is %.1f h later than expected arrival (LOW <= %g h, MEDIUM <= %g h, otherwise HIGH).', $hours, $low, $med)];
    }
}
