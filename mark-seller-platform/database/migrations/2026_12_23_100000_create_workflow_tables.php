<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fluxos de agentes (ex.: Design -> Copy -> Redes sociais), artes geradas e posts para publicar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('workflow', 60)->nullable()->after('agent_id')->index();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('zernio_profile_id', 64)->nullable()->after('phone');
        });

        Schema::create('task_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();        // pedido (raiz)
            $table->foreignId('source_task_id')->nullable()->constrained('tasks')->nullOnDelete(); // passo que a criou
            $table->string('kind', 20)->default('imagem');
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('mime', 60)->default('image/png');
            $table->text('prompt')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });

        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('task_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained('task_assets')->nullOnDelete();
            $table->text('caption');
            $table->json('hashtags')->nullable();
            $table->json('platforms')->nullable();          // redes sugeridas pelo agente
            $table->string('suggested_time')->nullable();
            $table->string('status', 20)->default('rascunho')->index();
            $table->timestamp('scheduled_for')->nullable();
            $table->json('published_accounts')->nullable();
            $table->string('zernio_post_id', 64)->nullable();
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('task_assets');
        Schema::table('clients', fn (Blueprint $t) => $t->dropColumn('zernio_profile_id'));
        Schema::table('tasks', fn (Blueprint $t) => $t->dropColumn('workflow'));
    }
};
