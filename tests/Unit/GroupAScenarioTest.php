<?php
namespace Tests\Unit;

use App\Models\Shipment;
use App\Services\EtaService;
use Tests\TestCase;

/** Group A: delay threshold 12 h (LOW up to 6 h, MEDIUM up to 12 h, HIGH above). */
class GroupAScenarioTest extends TestCase
{
    private function evaluate(float $lateHours): array
    {
        config(['cargotrace.delay.low_hours' => 6, 'cargotrace.delay.medium_hours' => 12]);
        $exp = now();
        $s = new Shipment(['expected_arrival' => $exp, 'estimated_arrival' => $exp->copy()->addMinutes((int) ($lateHours * 60))]);
        return (new EtaService())->evaluate($s); // no constructor args: values come from config
    }

    public function test_group_a_bands_use_configured_threshold(): void
    {
        $this->assertSame('LOW', $this->evaluate(5)['level']);
        $this->assertSame('MEDIUM', $this->evaluate(12)['level']);
        $this->assertSame('HIGH', $this->evaluate(12.5)['level']);
    }

    public function test_early_arrival_is_not_delayed(): void
    {
        $this->assertFalse($this->evaluate(-3)['delayed']);
    }
}
