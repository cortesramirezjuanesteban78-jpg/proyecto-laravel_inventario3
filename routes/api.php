<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoriaController;
use App\Http\Controllers\Api\ClienteController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\ProveedorController;
use App\Http\Controllers\Api\ReporteController;
use App\Http\Controllers\Api\UsuarioController;
use App\Http\Controllers\Api\VentaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — SuperFresco (Mobile Flutter / Dart Backend)
|--------------------------------------------------------------------------
*/

// ─── Rutas Públicas ──────────────────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login',    [AuthController::class, 'login']);
});

// Catálogo público accesible sin token o con token (para explorar productos y categorías)
Route::get('/productos',      [ProductoController::class, 'index']);
Route::get('/productos/{id}', [ProductoController::class, 'show']);

Route::get('/categorias',     [CategoriaController::class, 'index']);
Route::get('/categorias/{id}',[CategoriaController::class, 'show']);

// ─── Rutas Protegidas (Requieren Header: Authorization: Bearer <token>) ───────
Route::middleware('auth:sanctum')->group(function () {

    // ── Autenticación y Perfil del Usuario ──
    Route::prefix('auth')->group(function () {
        Route::get('/me',          [AuthController::class, 'me']);
        Route::put('/profile',     [AuthController::class, 'updateProfile']);
        Route::post('/logout',     [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
    });

    // ── Dashboard Adaptativo según Rol (Admin, Empleado, Cliente) ──
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // ── Ventas y Facturación (Clientes ven sus pedidos; Admins ven todas) ──
    Route::get('/ventas',                  [VentaController::class, 'index']);
    Route::post('/ventas',                 [VentaController::class, 'store']);
    Route::get('/ventas/{id}',             [VentaController::class, 'show']);
    Route::get('/ventas/{id}/factura',     [VentaController::class, 'factura']);
    Route::get('/ventas/{id}/factura/pdf', [VentaController::class, 'facturaPdf']);
    Route::delete('/ventas/{id}',          [VentaController::class, 'destroy'])->middleware('role:administrador');

    // ── Clientes (Para asignación de ventas en caja y CRM) ──
    Route::get('/clientes',      [ClienteController::class, 'index']);
    Route::get('/clientes/{id}', [ClienteController::class, 'show']);
    Route::post('/clientes',     [ClienteController::class, 'store'])->middleware('role:administrador,empleado');
    Route::put('/clientes/{id}', [ClienteController::class, 'update'])->middleware('role:administrador,empleado');

    // ── Gestión Operativa de Productos (Admin y Empleado) ──
    Route::middleware('role:administrador,empleado')->group(function () {
        Route::post('/productos',                      [ProductoController::class, 'store']);
        Route::post('/productos/{id}',                 [ProductoController::class, 'update']); // Facilidad para multipart/form-data en Flutter
        Route::put('/productos/{id}',                  [ProductoController::class, 'update']);
        Route::delete('/productos/{id}',               [ProductoController::class, 'destroy']);
        Route::patch('/productos/{id}/toggle-estado',  [ProductoController::class, 'toggleEstado']);
    });

    // ── Inventario y Almacén en Tiempo Real (Admin y Empleado) ──
    Route::middleware('role:administrador,empleado')->prefix('inventario')->group(function () {
        Route::get('/',             [InventarioController::class, 'index']);
        Route::get('/stock-live',   [InventarioController::class, 'stockLive']);
        Route::get('/movimientos',  [InventarioController::class, 'movimientos']);
        Route::post('/{id}/mover',  [InventarioController::class, 'mover']);
    });

    // ── Módulos Exclusivos de Administrador ──
    Route::middleware('role:administrador')->group(function () {

        // Categorías
        Route::post('/categorias',        [CategoriaController::class, 'store']);
        Route::put('/categorias/{id}',    [CategoriaController::class, 'update']);
        Route::delete('/categorias/{id}', [CategoriaController::class, 'destroy']);

        // Proveedores
        Route::get('/proveedores',                      [ProveedorController::class, 'index']);
        Route::get('/proveedores/{id}',                 [ProveedorController::class, 'show']);
        Route::post('/proveedores',                     [ProveedorController::class, 'store']);
        Route::put('/proveedores/{id}',                 [ProveedorController::class, 'update']);
        Route::delete('/proveedores/{id}',              [ProveedorController::class, 'destroy']);
        Route::patch('/proveedores/{id}/toggle-estado', [ProveedorController::class, 'toggleEstado']);

        // Gestión de Usuarios y Roles
        Route::get('/usuarios',                       [UsuarioController::class, 'index']);
        Route::get('/usuarios/{id}',                  [UsuarioController::class, 'show']);
        Route::post('/usuarios',                      [UsuarioController::class, 'store']);
        Route::put('/usuarios/{id}',                  [UsuarioController::class, 'update']);
        Route::patch('/usuarios/{id}/cambiar-rol',    [UsuarioController::class, 'cambiarRol']);
        Route::patch('/usuarios/{id}/toggle-estado',  [UsuarioController::class, 'toggleEstado']);
        Route::delete('/usuarios/{id}',               [UsuarioController::class, 'destroy']);

        // Reportes Anuales
        Route::get('/reportes',             [ReporteController::class, 'index']);
        Route::get('/reportes/export/pdf',  [ReporteController::class, 'exportPdf']);
    });

});
