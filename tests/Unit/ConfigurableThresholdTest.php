<?php
namespace Tests\Unit;

use App\Models\Shipment;
use App\Services\EtaService;
use Tests\TestCase;

/** The delay bands come from config (env), so any course scenario (12 h, 18 h, 24 h ...) needs no code change. */
class ConfigurableThresholdTest extends TestCase
{
    private function level(float $lateHours, float $medium): string
    {
        config(['cargotrace.delay.low_hours' => 6, 'cargotrace.delay.medium_hours' => $medium]);
        $exp = now();
        $s = new Shipment(['expected_arrival' => $exp, 'estimated_arrival' => $exp->copy()->addMinutes((int) ($lateHours * 60))]);
        return (new EtaService())->evaluate($s)['level'];
    }

    public function test_default_brief_bands(): void
    {
        $this->assertSame('LOW', $this->level(6, 24));
        $this->assertSame('MEDIUM', $this->level(24, 24));
        $this->assertSame('HIGH', $this->level(24.5, 24));
    }

    public function test_changing_the_threshold_changes_the_result(): void
    {
        $this->assertSame('MEDIUM', $this->level(15, 18));
        $this->assertSame('HIGH', $this->level(15, 12));
    }
}
