<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\AiReceiptController;
use App\Http\Controllers\Api\CustomerController; // <--- ESTO FALTABA
use App\Http\Controllers\CreditController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\Api\CashRegisterController;
use App\Http\Controllers\Api\WebAuthnController;
use Illuminate\Session\Middleware\StartSession;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\Master\MasterDashboardController;
use App\Http\Controllers\Api\Master\CompanyController;

// RUTAS PÚBLICAS (No requieren llave)
Route::post('/login', [AuthController::class, 'login']);

// RUTAS PROTEGIDAS (Requieren Token de Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', fn (Request $request) => $request->user());
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/sales', [SaleController::class, 'store']);
    Route::get('/dashboard/stats', [DashboardController::class, 'getStats']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::put('/profile', [ProfileController::class, 'update']);
    
    Route::get('/customers', [CustomerController::class, 'index']);
    Route::get('/customers/search/{document_id}', [CustomerController::class, 'search']);
    
    Route::post('/purchases', [PurchaseController::class, 'store']);
    Route::post('/ai/scan-receipt', [AiReceiptController::class, 'scan']);
    Route::get('/credits', [CreditController::class, 'index']);
    Route::post('/credits/{id}/payments', [CreditController::class, 'storePayment']);

    Route::get('/cash-register/current', [CashRegisterController::class, 'current']);
    Route::post('/cash-register/open', [CashRegisterController::class, 'open']);
    Route::post('/cash-register/close', [CashRegisterController::class, 'close']);
    Route::get('/cash-register/history', [CashRegisterController::class, 'history']);
});
// --- BIOMÉTRICO (WEBAUTHN / PASSKEYS) ---
Route::middleware([StartSession::class])->group(function () {
    // Login biométrico (público)
    Route::post('/webauthn/login/options', [WebAuthnController::class, 'loginOptions']);
    Route::post('/webauthn/login', [WebAuthnController::class, 'login']);

    // Registro y estado (requiere estar logueado con Sanctum)
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/webauthn/status', [WebAuthnController::class, 'status']);
        Route::post('/webauthn/register/options', [WebAuthnController::class, 'registerOptions']);
        Route::post('/webauthn/register', [WebAuthnController::class, 'register']);
        Route::get('/webauthn/passkeys', [WebAuthnController::class, 'index']);
        Route::delete('/webauthn/passkeys/{passkey}', [WebAuthnController::class, 'destroy']);
    });

    // --- CONSOLA MASTER (SUPER ADMIN / ROOT) ---
Route::middleware(['auth:sanctum', 'super_admin'])->prefix('master')->group(function () {
    Route::get('/dashboard', [MasterDashboardController::class, 'stats']);
    Route::get('/companies', [CompanyController::class, 'index']);
    Route::post('/companies', [CompanyController::class, 'store']);
    Route::put('/companies/{company}', [CompanyController::class, 'update']);
    Route::patch('/companies/{company}/toggle', [CompanyController::class, 'toggleStatus']);
    Route::post('/companies/{company}/impersonate', [CompanyController::class, 'impersonate']);
});
});