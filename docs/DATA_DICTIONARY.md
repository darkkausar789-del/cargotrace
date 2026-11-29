# Data dictionary

All tables have `id` (PK) and `created_at` / `updated_at` unless noted.

| Table | Column | Type | Notes |
|---|---|---|---|
| users | name, email (unique), password | string | password hashed (`hashed` cast) |
| users | role | string, indexed | `admin`, `operator`, `customer`; not mass-assignable |
| carriers | name (unique), code (unique, max 10) | string | logistics operator |
| locations | name (unique), country (2 letters) | string | ports used as origin/destination |
| locations | latitude, longitude | decimal(10,7) | consistent coordinates for the map |
| shipments | shipment_number | string, unique | e.g. `CT-26-00001`, set by `ShipmentService` |
| shipments | customer_id | FK users | owner; customers only see their own |
| shipments | carrier_id, origin_id, destination_id | FK carriers / locations | origin and destination must differ |
| shipments | cargo_type, weight_kg, volume_m3 | string, decimal | weight and volume must be > 0 |
| shipments | expected_departure, expected_arrival | datetime | planned schedule; arrival must be after departure |
| shipments | estimated_arrival | datetime | current ETA; compared with expected_arrival for delay |
| shipments | cargo_value, currency | decimal(15,2), char(3) | optional; amount in its own currency (ISO 4217 code) |
| shipments | base_value, base_currency | decimal(15,2), char(3) | cargo value converted once, at creation, into the base currency |
| shipments | exchange_rate, rate_at | decimal(18,8), datetime | rate used for that conversion and when; never recalculated |
| shipments | status | string, indexed | `CREATED, BOOKED, PICKED_UP, IN_TRANSIT, DELIVERED`; not mass-assignable |
| shipment_items | shipment_id (FK, cascade), description, quantity, weight_kg | | detail of cargo lines |
| tracking_events | shipment_id (FK, cascade) | | append-only history |
| tracking_events | event_type | string, indexed | status name, `UPDATE` (position) or `EXCEPTION` |
| tracking_events | occurred_at | datetime | not earlier than the latest event, not in the future |
| tracking_events | location_id (FK, nullable), latitude, longitude | | position of the event |
| tracking_events | description, created_by (FK users) | | who recorded it |
| shipment_exceptions | shipment_id (FK, cascade) | | disruption on a shipment |
| shipment_exceptions | type | string | `CUSTOMS_HOLD, WEATHER_DELAY, PORT_CONGESTION, DAMAGED, MISROUTED, DOCUMENTATION_ISSUE` |
| shipment_exceptions | severity, status | string | `LOW/MEDIUM/HIGH`; `OPEN -> INVESTIGATING -> RESOLVED` |
| shipment_exceptions | detected_at, resolved_at, reported_by | datetime, FK | detection and resolution time |
| notifications | user_id (FK), shipment_id (FK, nullable), message, read_at | | in-app notifications |
| audit_logs | user_id (FK, nullable), action, entity_type, entity_id, details | | who did what to which entity |

Design decisions: `shipments hasMany tracking_events` because a shipment has many historical events and old events are never overwritten;
a shipment `belongsTo` one customer, one carrier, one origin and one destination; items cascade-delete with their shipment;
`tracking_events` has a composite index on `(shipment_id, occurred_at)` for the timeline query; soft delete is not used.

Currency design: amounts are stored as fixed-precision decimals (never floats), with an ISO 4217 code. A shipment keeps the rate that was used at creation, so old totals do not change when rates change. Dashboard totals are shown per currency and converted to the base currency (`BASE_CURRENCY`). Rates in `config/cargotrace.php` are static demo values.
