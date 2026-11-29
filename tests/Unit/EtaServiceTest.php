<?php
namespace Tests\Unit;

use App\Models\Shipment;
use App\Services\EtaService;
use Tests\TestCase;

class EtaServiceTest extends TestCase
{
    private function level(float $lateHours, int $low = 6, int $med = 24): array
    {
        $exp = now();
        $s = new Shipment(['expected_arrival' => $exp, 'estimated_arrival' => $exp->copy()->addMinutes((int) ($lateHours * 60))]);
        return (new EtaService($low, $med))->evaluate($s);
    }

    public function test_on_time_when_eta_not_after_expected(): void
    {
        $this->assertSame('ON_TIME', $this->level(0)['level']);
        $this->assertFalse($this->level(-5)['delayed']);
    }

    public function test_default_bands_low_medium_high(): void
    {
        $this->assertSame('LOW', $this->level(3)['level']);
        $this->assertSame('LOW', $this->level(6)['level']);
        $this->assertSame('MEDIUM', $this->level(7)['level']);
        $this->assertSame('MEDIUM', $this->level(24)['level']);
        $this->assertSame('HIGH', $this->level(25)['level']);
    }

    public function test_group_threshold_changes_result(): void
    {
        $this->assertSame('HIGH', $this->level(15, 6, 12)['level']);   // Group A
        $this->assertSame('MEDIUM', $this->level(15, 6, 18)['level']); // Group B
    }
}
