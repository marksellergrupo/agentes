<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Agência automática (etapa 1):
 *  - clients ganha o briefing completo (site, redes, oferta, público, objectivo, verba) e o modo de autonomia;
 *  - pipeline_runs / pipeline_steps: trabalho de vários agentes com dependências (ex.: onboarding);
 *  - client_briefs: o dossiê do cliente, versionado, lido por todos os agentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('website')->nullable()->after('phone');
            $table->text('social_links')->nullable()->after('website');
            $table->text('offer')->nullable()->after('social_links');            // produtos/serviços
            $table->text('target_audience')->nullable()->after('offer');
            $table->string('average_ticket', 120)->nullable()->after('target_audience');
            $table->string('main_goal', 40)->nullable()->after('average_ticket');
            $table->decimal('monthly_ad_budget', 14, 2)->nullable()->after('main_goal'); // em Kz
            $table->text('competitors')->nullable()->after('monthly_ad_budget');
            // automatico: os agentes avançam sozinhos | supervisionado: param nos pontos de controlo
            $table->string('autonomy', 16)->default('automatico')->after('competitors');
        });

        Schema::create('pipeline_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('pipeline', 60);
            $table->string('status', 24)->default('em_execucao')->index();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'pipeline']);
        });

        Schema::create('pipeline_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pipeline_run_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('agent_code', 8);
            $table->json('depends_on')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('checkpoint')->default(false);
            $table->string('status', 24)->default('aguarda')->index();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->longText('output')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['pipeline_run_id', 'key']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('pipeline_step_id')->nullable()->after('workflow')->constrained()->nullOnDelete();
        });

        Schema::create('client_briefs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('content');          // dossiê em Markdown (é o que os agentes lêem)
            $table->json('data')->nullable();     // campos estruturados, quando o agente os devolve
            $table->foreignId('pipeline_run_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['client_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_briefs');
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pipeline_step_id');
        });
        Schema::dropIfExists('pipeline_steps');
        Schema::dropIfExists('pipeline_runs');
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['website', 'social_links', 'offer', 'target_audience', 'average_ticket', 'main_goal', 'monthly_ad_budget', 'competitors', 'autonomy']);
        });
    }
};
