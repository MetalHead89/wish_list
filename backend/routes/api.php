<?php
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\WishlistController;
use App\Http\Controllers\ItemController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
// Публичные маршруты (без авторизации)
// ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/telegram', [AuthController::class, 'telegram']);
Route::post('/auth/refresh', [AuthController::class, 'refresh']);

// Публичная страница вишлиста
Route::get('/wishlists/{slug}', [WishlistController::class, 'showBySlug']);

// ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
// Защищённые маршруты (только для авторизованных)
// ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
Route::middleware('auth:api')->group(function () {
    // Профиль
    Route::get('/user', fn () => response()->json(Auth::user()));
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Вишлисты
    Route::apiResource('wishlists', WishlistController::class)
        ->except(['show']); // show заменён на showBySlug

    // Желания (вложенный ресурс)
    Route::apiResource('wishlists.items', ItemController::class);

    // Бронирование (отдельный endpoint)
    Route::post('/items/{item}/reserve', [ItemController::class, 'reserve']);
    Route::post('/items/{item}/unreserve', [ItemController::class, 'unreserve']);
});
