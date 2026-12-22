<?php

use App\Domain\Agents\Models\AgentArea;
use App\Domain\Billing\Models\Plan;
use Illuminate\Support\Facades\Route;

// Página pública de venda dos pacotes.
Route::get('/', fn () => view('site.home', [
    'planos' => Plan::available()->get(),
    'areas' => AgentArea::orderBy('code')->get(),
    'totalAgentes' => App\Domain\Agents\Models\Agent::where('active', true)->count(),
]))->name('home');

// Escolher um pacote no site: guarda a escolha e leva ao registo do portal (/app).
Route::get('/comecar/{plan:slug}', function (Plan $plan) {
    abort_unless($plan->active && $plan->is_public, 404);
    session(['plano_escolhido' => $plan->slug]);

    return redirect(auth()->check() ? '/app' : '/app/register');
})->name('comecar');

// Artes geradas pelos agentes: endereço assinado (expira), usado no portal, no admin e na página dos agentes.
Route::get('/artes/{asset}', function (App\Domain\Workflows\Models\TaskAsset $asset) {
    return response($asset->bytes(), 200, [
        'Content-Type' => $asset->mime,
        'Content-Disposition' => (request()->boolean('download') ? 'attachment' : 'inline').'; filename="'.$asset->filename().'"',
        'Cache-Control' => 'private, max-age=86400',
    ]);
})->middleware('signed')->name('artes.ver');

// Página dos agentes (public/agentes/index.html), que usa a API em /api.
Route::redirect('/agentes', '/agentes/');
