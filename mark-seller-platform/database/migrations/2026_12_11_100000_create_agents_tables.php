<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_areas', function (Blueprint $table) {
            $table->string('code', 4)->primary();
            $table->string('name');
            $table->text('purpose');
            $table->timestamps();
        });

        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->string('code', 8)->unique();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('area_code', 4)->index();
            $table->foreign('area_code')->references('code')->on('agent_areas')->restrictOnDelete();
            $table->unsignedTinyInteger('phase')->default(4);
            $table->boolean('priority')->default(false);
            $table->boolean('active')->default(true);
            $table->foreignId('current_version_id')->nullable();
            $table->timestamps();
        });

        Schema::create('agent_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('model')->nullable();
            $table->json('allowed_tools');
            $table->json('output_schema')->nullable();
            $table->json('definition');
            $table->string('hash', 64);
            $table->string('source', 16)->default('yaml');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['agent_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_versions');
        Schema::dropIfExists('agents');
        Schema::dropIfExists('agent_areas');
    }
};
