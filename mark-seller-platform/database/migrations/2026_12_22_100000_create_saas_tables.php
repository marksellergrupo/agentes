<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Plataforma vendável (SaaS): cada empresa regista-se, escolhe um pacote e gere os seus pedidos.
 *
 *  - clients passa a ser a "empresa" (tenant): ganha slug (URL do portal), NIF e contactos.
 *  - client_user ganha o papel da pessoa na empresa: administrador | membro | gestor (equipa Mark Seller).
 *  - plans / subscriptions / payments: pacotes, assinatura de cada empresa e pagamentos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('slug')->nullable()->after('name');
            $table->string('nif', 32)->nullable()->after('location');
            $table->string('email')->nullable()->after('nif');
            $table->string('phone', 32)->nullable()->after('email');
        });

        foreach (DB::table('clients')->orderBy('id')->get(['id', 'name']) as $c) {
            DB::table('clients')->where('id', $c->id)->update(['slug' => Str::slug($c->name).'-'.$c->id]);
        }

        Schema::table('clients', function (Blueprint $table) {
            $table->unique('slug');
        });

        // As ligações existentes eram da equipa da agência: ficam como "gestor".
        Schema::table('client_user', function (Blueprint $table) {
            $table->string('role', 20)->default('gestor')->after('user_id');
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('tagline')->nullable();
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2)->default(0);           // por período, em Kz
            $table->string('currency', 3)->default('AOA');
            $table->unsignedSmallInteger('period_days')->default(30);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->unsignedInteger('monthly_requests')->nullable(); // null = sem limite
            $table->unsignedSmallInteger('max_users')->default(1);
            $table->string('agent_tier', 20)->default('especialistas'); // especialistas | directores | completo
            $table->decimal('monthly_cost_cap_usd', 10, 2)->nullable(); // protecção interna de custo de IA
            $table->json('features')->nullable();                   // linhas mostradas na página de preços
            $table->boolean('is_public')->default(true);
            $table->boolean('highlighted')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('status', 24)->index(); // experimental | pendente_pagamento | activa | expirada | cancelada
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable()->index();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('reference', 32)->unique();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('AOA');
            $table->unsignedSmallInteger('period_days');
            $table->string('method', 24);          // transferencia | multicaixa_express | deposito
            $table->string('status', 16)->index(); // pendente | confirmado | rejeitado
            $table->string('proof_path')->nullable();
            $table->text('payer_note')->nullable();
            $table->text('admin_note')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');

        Schema::table('client_user', function (Blueprint $table) {
            $table->dropColumn(['role', 'created_at', 'updated_at']);
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'nif', 'email', 'phone']);
        });
    }
};
