<?php
namespace Tests\Unit;

use App\Services\CurrencyService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CurrencyServiceTest extends TestCase
{
    private function useRates(): void
    {
        config(['cargotrace.base_currency' => 'USD', 'cargotrace.rates' => ['USD' => 1, 'EUR' => 0.5, 'IDR' => 16000]]);
    }

    public function test_converts_to_base_currency_and_returns_the_rate_used(): void
    {
        $this->useRates();
        [$amount, $rate] = (new CurrencyService())->convert(1000, 'EUR');
        $this->assertEqualsWithDelta(2000, $amount, 0.001);
        $this->assertEqualsWithDelta(2, $rate, 0.0000001);

        [$amount] = (new CurrencyService())->convert(16000000, 'IDR');
        $this->assertEqualsWithDelta(1000, $amount, 0.01);
    }

    public function test_base_to_base_is_unchanged(): void
    {
        $this->useRates();
        [$amount, $rate] = (new CurrencyService())->convert(123.45, 'USD');
        $this->assertEqualsWithDelta(123.45, $amount, 0.001);
        $this->assertEqualsWithDelta(1, $rate, 0.0000001);
    }

    public function test_unsupported_currency_is_rejected(): void
    {
        $this->useRates();
        $this->expectException(ValidationException::class);
        (new CurrencyService())->convert(10, 'XXX');
    }
}
