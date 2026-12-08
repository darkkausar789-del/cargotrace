# Global scenario settings

The lecturer confirmed that the project uses one global scenario, not a per-group scenario. The defaults below are active; change them only when required.

| Topic | Where | Change |
| --- | --- | --- |
| Delay thresholds | `.env`: `DELAY_LOW_HOURS`, `DELAY_MEDIUM_HOURS` (default 6 / 24 from the brief example) | Change only if the lecturer gives different numbers. No code change. Run `php artisan config:clear`. |
| Base currency | `.env`: `BASE_CURRENCY` | Must exist in `config/cargotrace.php` `rates`. |
| Supported currencies and rates | `config/cargotrace.php` `rates` (units per 1 USD, demo values) | Add or remove currencies, update rates. For real rates use a rate API (Laravel HTTP Client) or an admin-managed table. |
| Is currency required? | `ShipmentController@store` rules | Currently optional (`nullable`). Make `cargo_value` and `currency` `required` if it should be mandatory. |
| Should rates update? | `CurrencyService` | Currently converted once at creation and stored. If revaluation is wanted, add a recalculation job and keep the old rate for audit. |
| Ports and lanes | `DatabaseSeeder` `LANES` and the `Location::create` list | Add or remove ports; keep Singapore = id 2 and Rotterdam = id 6 or update the Postman collection. |
| KPI | `DashboardController` and the dashboard cards in `cargotrace.js` | Delay/exception rates, on-time rate, average delay and average exception resolution time are all shown. Remove or highlight the ones that are not needed. |
| Exception focus | Seeder (exception types are uniform) | Weight the types that should be emphasised. |
| Text | `README.md` | Update the scenario section, live URL and attribution line. |
