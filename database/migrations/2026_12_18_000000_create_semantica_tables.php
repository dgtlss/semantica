<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('semantica_indexes', function (Blueprint $t) {
            $t->string('type')->primary();
            foreach (['active', 'previous', 'building'] as $column) {
                $t->json($column)->nullable();
            }
            $t->string('checkpoint')->nullable();
        });
        Schema::create('semantica_embeddings', function (Blueprint $t) {
            $t->id();
            $t->uuid('generation');
            $t->string('embeddable_type');
            $t->string('embeddable_id');
            $t->longText('embedding');
            $t->char('fingerprint', 64);
            $t->timestamps();
            $t->unique(['generation', 'embeddable_type', 'embeddable_id'], 'semantica_identity');
            $t->index(['generation', 'id']);
        });
        Schema::create('semantica_changes', function (Blueprint $t) {
            $t->uuid('generation');
            $t->string('key');
            $t->uuid('revision');
            $t->primary(['generation', 'key']);
        });
        Schema::create('semantica_usage', function (Blueprint $t) {
            $t->id();
            $t->string('provider');
            $t->string('model');
            $t->unsignedBigInteger('tokens')->nullable();
            $t->decimal('cost', 22, 12)->nullable();
            $t->string('currency', 3)->nullable();
            $t->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['usage', 'changes', 'embeddings', 'indexes'] as $name) {
            Schema::dropIfExists('semantica_'.$name);
        }
    }
};
