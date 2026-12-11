<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Modelo de 7 campos: objectivo, contexto, responsável, colaboradores, entrega, prazo, validação.
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('parent_task_id')->nullable()->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('root_task_id')->nullable()->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('level')->default(0);

            $table->string('title');
            $table->text('objective');
            $table->longText('context')->nullable();
            $table->json('collaborators')->nullable();
            $table->text('expected_deliverable')->nullable();
            $table->string('due')->nullable();
            $table->date('due_date')->nullable();
            $table->string('validation')->nullable();

            $table->string('status', 24)->default('pendente');
            $table->text('error')->nullable();

            // Totais da árvore (preenchidos na tarefa raiz).
            $table->unsignedInteger('api_calls')->default(0);
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 10, 4)->default(0);

            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('due_date');
            $table->index(['client_id', 'status']);
        });

        Schema::create('task_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_version_id')->constrained()->restrictOnDelete();
            $table->string('engine', 16);
            $table->string('model');
            $table->longText('input');
            $table->longText('output')->nullable();
            $table->string('status', 16)->default('em_execucao');
            $table->string('stop_reason', 24)->nullable();
            $table->unsignedInteger('api_calls')->default(0);
            $table->unsignedBigInteger('input_tokens')->default(0);
            $table->unsignedBigInteger('output_tokens')->default(0);
            $table->unsignedBigInteger('cache_read_tokens')->default(0);
            $table->unsignedBigInteger('cache_write_tokens')->default(0);
            $table->decimal('cost_usd', 10, 4)->default(0);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('tool_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_run_id')->constrained()->cascadeOnDelete();
            $table->string('tool');
            $table->json('parameters')->nullable();
            $table->longText('result')->nullable();
            $table->boolean('is_error')->default(false);
            $table->timestamps();
        });

        Schema::create('deliverables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 32)->default('texto');
            $table->longText('content');
            $table->string('file')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 16)->default('pendente')->index();
            $table->timestamps();
        });

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('deliverable_id')->constrained()->cascadeOnDelete();
            // Sempre uma pessoa: um agente nunca aprova.
            $table->foreignId('approver_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 16);
            $table->text('comment')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('deliverables');
        Schema::dropIfExists('tool_calls');
        Schema::dropIfExists('task_runs');
        Schema::dropIfExists('tasks');
    }
};
