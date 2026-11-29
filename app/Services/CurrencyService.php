<?php
namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Converts amounts using the configured demo rates (units per 1 USD). The caller stores the returned rate with the record. */
class CurrencyService
{
    public function base(): string { return config('cargotrace.base_currency'); }

    public function supported(): array { return array_keys(config('cargotrace.rates')); }

    /** @return array{0: float, 1: float} [converted amount, rate used (units of $to per 1 unit of $from)] */
    public function convert(float $amount, string $from, ?string $to = null): array
    {
        $to ??= $this->base();
        $rates = config('cargotrace.rates');
        foreach ([$from, $to] as $code) {
            if (! isset($rates[$code])) {
                throw ValidationException::withMessages(['currency' => ["Unsupported currency {$code}."]]);
            }
        }
        $rate = $rates[$to] / $rates[$from];
        return [round($amount * $rate, 2), round($rate, 8)];
    }
}
