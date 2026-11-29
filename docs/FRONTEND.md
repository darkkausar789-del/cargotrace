# CargoTrace front-end (Blade + Leaflet)

Files in this package: `resources/views/app.blade.php`, `routes/web.php`, `routes/api.php` (adds /api/customers and /api/exceptions),
`app/Http/Controllers/Api/LookupController.php`, `public/css/cargotrace.css`, `public/js/cargotrace.js`.

Copy them over the project, then run `php artisan optimize:clear`, `php artisan serve` and open http://127.0.0.1:8000.
Needs an internet connection for Leaflet and OpenStreetMap tiles.
