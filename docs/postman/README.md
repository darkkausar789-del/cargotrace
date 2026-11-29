# Postman collection

1. Start the app: `php artisan migrate:fresh --seed` then `php artisan serve`.
2. In Postman: Import `CargoTrace.postman_collection.json` and `CargoTrace.local.postman_environment.json`, select the "CargoTrace local" environment.
3. Right-click the collection, Run collection, keep the order. Each request has tests (status codes and key fields).

Folders: 00 Auth, 01 Lifecycle (create, invalid transition, tracking, exception, delay, 403/404), 02 Read endpoints (filters, dashboard, master data), 03 Security checks (401/403).
Requests log in with the demo accounts and store the token in the `token` variable, so no manual copy is needed.
The weather request needs internet access; 502/503 are treated as handled errors.
For production, change `baseUrl` to the deployed URL (or add a new environment).
