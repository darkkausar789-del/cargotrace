# CargoTrace – Global Shipment Visibility & Tracking Platform

Web Programming 2 final project (Laravel 12, MySQL, Sanctum, Blade, Vanilla JS, Chart.js, Leaflet).
Logistics operators manage shipments and tracking events; customers follow status, ETA, timeline and route on a map.

## Scenario

A global scenario: sea lanes between Asia, Europe, North America and Oceania, with cargo values in several currencies.
Delay rules and the base currency are configuration, not code (`.env`). The lecturer confirmed the global scenario; see `docs/NEUTRAL_VERSION_CHANGES.md` for the tunable parameters.

| Item | Default |
|---|---|
| Delay bands | LOW up to 6 h, MEDIUM up to 24 h, HIGH above (`DELAY_LOW_HOURS`, `DELAY_MEDIUM_HOURS`) |
| Base currency | USD (`BASE_CURRENCY`) |
| Demo lanes | Asia - Europe (via Suez), Europe - New York, SE Asia - Sydney/Melbourne, East Asia - Los Angeles |
| Dashboard KPIs | Delay/exception rate, on-time delivery rate, average delay, average exception resolution time |

## Features

- Shipment lifecycle `CREATED -> BOOKED -> PICKED_UP -> IN_TRANSIT -> DELIVERED`; invalid transitions are rejected in the backend, `DELIVERED` is terminal.
- Append-only tracking events with timestamp ordering rules; timeline separates normal events from exceptions; current position from the latest valid event.
- Deterministic delay rules with the reason and values shown; exceptions with severity, status and detection/resolution time.
- Multi-currency cargo value: stored with an ISO currency code, converted once into the base currency, and the rate used is stored with the shipment.
- Role-based access (administrator, operator, customer) enforced on the server with a policy; administrators can manage users and roles; customers only see their own shipments.
- Leaflet + OpenStreetMap map with origin, destination, tracking points and popups; routes crossing the Pacific are drawn correctly.
- External API integrations via Laravel HTTP Client (Open-Meteo Weather & Open-Meteo Geocoding for coordinate lookup) with timeout and error handling. Weather is context only, not a delay prediction.
- Dashboard from database data with delay/exception rates and Chart.js visualizations, search, filters, sorting, server-side pagination, in-app notifications and an audit log.

## Setup

```bash
composer create-project laravel/laravel cargotrace && cd cargotrace
php artisan install:api
# copy this project's files over the Laravel app, then:
```
`.env` (MySQL 8+; create an empty database first):
```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=cargotrace
DB_USERNAME=root
DB_PASSWORD=
DELAY_LOW_HOURS=6
DELAY_MEDIUM_HOURS=24
BASE_CURRENCY=USD
```
```bash
php artisan migrate:fresh --seed
php artisan serve        # open http://127.0.0.1:8000
```
Demo accounts (password `password`): `admin@cargotrace.test`, `ops@cargotrace.test`, `andi@customer.test`, `sari@customer.test`.

Demo data is synthetic: 36 shipments on four lanes with positions along approximate sea-lane waypoints, delays from -6 h to +40 h, exceptions of all types and cargo values in nine currencies. The seeder regenerates it.

## Tests

```bash
php artisan test
```
Covers login and unauthenticated access, 403 for unauthorized actions, shipment CRUD and validation, status transitions and terminal state, timestamp ordering,
ETA/delay rules and configurable thresholds, exception flow, currency conversion and stored rates, the seeded data, and weather failure handling. Tests run on in-memory SQLite.

## API

JSON, Bearer token from `POST /api/login`. Success 200/201/204, 401 unauthenticated, 403 unauthorized, 404 not found, 422 validation.
Set `APP_DEBUG=false` in production so errors do not leak stack traces. A Postman collection is in `docs/postman` (see `docs/postman/README.md`).

| Method | Endpoint | Roles |
|---|---|---|
| POST | `/api/register`, `/api/login` | public |
| POST | `/api/logout`, GET `/api/user` | any |
| GET | `/api/shipments` (filters: `q,status,carrier_id,origin_id,destination_id,date_from,date_to,delay,sort,dir,per_page,page`) | any (customer: own) |
| POST | `/api/shipments` (optional `cargo_value` + `currency`) | admin, operator |
| GET | `/api/shipments/{id}` | owner, staff |
| PUT/PATCH | `/api/shipments/{id}` (status and cargo value are not editable here) | admin, operator |
| DELETE | `/api/shipments/{id}` | admin |
| GET/POST | `/api/shipments/{id}/tracking` | view: owner/staff, create: staff |
| GET/POST | `/api/shipments/{id}/exceptions` | view: owner/staff, create: staff |
| GET | `/api/exceptions`, PATCH `/api/exceptions/{id}` | list: any (scoped), update: staff |
| GET/POST | `/api/carriers`, `/api/locations` | read: any, create: admin |
| GET | `/api/geocode?q=...` | staff |
| GET/POST/PATCH/DELETE | `/api/users`, `/api/users/{id}` | admin |
| GET | `/api/customers` | staff |
| GET | `/api/currencies` | any |
| GET | `/api/shipments/{id}/weather` | owner, staff |
| GET | `/api/dashboard`, `/api/notifications`; PATCH `/api/notifications/read` | any |
| GET | `/api/audit-logs` | admin |

## Architecture

```mermaid
flowchart LR
    Browser["Browser (Blade + JS + Chart.js + Leaflet)"] -->|"Bearer Token"| Routes["Routes + auth:sanctum"]
    Routes --> Controllers["Controllers (Validate & Authorize)"]
    Controllers --> Services["Service Layer (Shipment, Tracking, ETA, Exception, Currency, Activity)"]
    Services --> Models["Eloquent ORM"]
    Models --> MySQL[("MySQL 8+")]
    Controllers -->|"Laravel HTTP Client"| OpenMeteo["Open-Meteo APIs (Weather & Geocoding)"]
```
`ShipmentService` (create, transitions, currency conversion at creation), `TrackingService` (append-only events), `EtaService` (delay rules), `ExceptionService` (exception lifecycle),
`CurrencyService` (conversion with configured rates), `ActivityService` (audit log, notifications). `ShipmentPolicy` authorizes shipment access.

## Data model

See `docs/DATA_DICTIONARY.md`.

```mermaid
erDiagram
  users ||--o{ shipments : "customer_id"
  carriers ||--o{ shipments : has
  locations ||--o{ shipments : "origin / destination"
  shipments ||--o{ shipment_items : contains
  shipments ||--o{ tracking_events : history
  shipments ||--o{ shipment_exceptions : disruptions
  locations |o--o{ tracking_events : at
  users ||--o{ tracking_events : created_by
  users ||--o{ notifications : receives
  users |o--o{ audit_logs : acts
```

## Security

Password hashing, Sanctum tokens, server-side policy and role checks, request validation on every write, Eloquent parameter binding,
`$fillable` allow-lists (`role`, `status` and the converted currency fields are not mass-assignable), login throttling, HTML escaping in the UI, secrets only in `.env` (git-ignored).

## Design decisions

These choices were made by the team. Each one is configuration, so it can change without touching the business logic.

| Decision | Choice | Why |
|---|---|---|
| Delay bands | LOW up to 6 h, MEDIUM up to 24 h, HIGH above | Matches the example rule in the course brief; sea lanes take weeks, so one day is a sensible MEDIUM limit |
| Base currency | USD | Common reference for global freight; change with BASE_CURRENCY |
| Cargo value | Optional, one currency per shipment, converted once at creation and the rate is stored | Totals never change retroactively |
| Exchange rates | Static demo values in config/cargotrace.php | No external dependency and deterministic tests; a rate API is future work |
| KPIs | On-time delivery rate (primary), delay/exception rates, average delay, average exception resolution time | Covers the KPIs named in the brief |
| Demo exceptions | Spread evenly over the six types | Neutral for a global scenario |
## Known limitations / future work

Email notifications are not implemented (in-app notifications are active). Exchange rates are static demo values (a live rate API is future work).
Shipment numbers derive from the highest id (the unique constraint prevents duplicates, but a retry on conflict is not implemented). Seeded positions are synthetic and follow approximate lanes.

## Deployment

Live URL: https://cargotrace-production-3c942d02.up.railway.app (hosted on Railway with Docker + MySQL). Demo account: `admin@cargotrace.test` / `password` or `ops@cargotrace.test` / `password`.

## Attribution

Laravel, Laravel Sanctum, Chart.js, Leaflet, OpenStreetMap contributors (map tiles), Open-Meteo (weather and geocoding APIs), Instrument Sans font (Google Fonts).
Parts of the code were developed with AI assistance and reviewed, tested, and verified by the author.
