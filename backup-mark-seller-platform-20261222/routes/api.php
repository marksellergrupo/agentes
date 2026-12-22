<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\TaskController;
use Illuminate\Support\Facades\Route;

/*
 * API da plataforma de agentes (prefixo /api). Autenticação por token Sanctum:
 * POST /api/login devolve o token; as restantes rotas exigem "Authorization: Bearer <token>".
 * Usada pela página /agentes/ e, mais tarde, pelo painel Angular e pelo portal do cliente.
 */

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1');

Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/agentes', [CatalogController::class, 'agentes']);
    Route::get('/clientes', [CatalogController::class, 'clientes']);

    Route::get('/pedidos', [TaskController::class, 'index']);
    Route::post('/pedidos', [TaskController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/pedidos/{pedido}', [TaskController::class, 'show']);
    Route::post('/pedidos/{pedido}/decisao', [TaskController::class, 'decide']);
    Route::post('/pedidos/{pedido}/repetir', [TaskController::class, 'retry']);
});
