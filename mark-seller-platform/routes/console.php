<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Assinaturas cujo período terminou passam a "expirada" (o acesso já é bloqueado na hora; isto acerta o estado guardado).
Schedule::call(fn () => app(\App\Domain\Billing\Services\SubscriptionService::class)->expireOverdue())
    ->daily()
    ->name('assinaturas:expirar')
    ->withoutOverlapping();
