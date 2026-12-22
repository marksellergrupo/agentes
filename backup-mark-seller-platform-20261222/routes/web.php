<?php

use Illuminate\Support\Facades\Route;

// Página dos agentes (public/agentes/index.html), que usa a API em /api.
Route::redirect('/', '/agentes/');
Route::redirect('/agentes', '/agentes/');
