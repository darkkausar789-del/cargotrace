<?php
use App\Http\Controllers\Api\{AuthController, DashboardController, ExceptionController, GeocodeController, LookupController, MasterDataController, ShipmentController, TrackingController, UserController, WeatherController};
use Illuminate\Support\Facades\Route;

Route::post('register', [AuthController::class, 'register'])->middleware('throttle:10,1');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('user', [AuthController::class, 'user']);

    Route::apiResource('shipments', ShipmentController::class); // PUT/PATCH included
    Route::get('shipments/{shipment}/tracking', [TrackingController::class, 'index']);
    Route::post('shipments/{shipment}/tracking', [TrackingController::class, 'store']);
    Route::get('shipments/{shipment}/exceptions', [ExceptionController::class, 'index']);
    Route::post('shipments/{shipment}/exceptions', [ExceptionController::class, 'store']);
    Route::get('exceptions', [LookupController::class, 'exceptions']);
    Route::patch('exceptions/{exception}', [ExceptionController::class, 'update']);
    Route::get('shipments/{shipment}/weather', WeatherController::class);
    Route::get('geocode', GeocodeController::class);

    Route::get('users', [UserController::class, 'index']);
    Route::post('users', [UserController::class, 'store']);
    Route::patch('users/{user}', [UserController::class, 'update']);
    Route::delete('users/{user}', [UserController::class, 'destroy']);

    Route::get('customers', [LookupController::class, 'customers']);
    Route::get('currencies', [LookupController::class, 'currencies']);
    Route::get('carriers', [MasterDataController::class, 'carriers']);
    Route::post('carriers', [MasterDataController::class, 'storeCarrier']);
    Route::get('locations', [MasterDataController::class, 'locations']);
    Route::post('locations', [MasterDataController::class, 'storeLocation']);

    Route::get('dashboard', DashboardController::class);
    Route::get('audit-logs', [DashboardController::class, 'audit']);
    Route::get('notifications', [DashboardController::class, 'notifications']);
    Route::patch('notifications/read', [DashboardController::class, 'readNotifications']);
});
