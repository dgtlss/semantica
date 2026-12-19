<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('semantica_embeddings', function (Blueprint $table) {
            $table->unsignedInteger('part')->default(0);
            $table->unsignedInteger('parts')->default(1);
            $table->dropUnique('semantica_identity');
            $table->unique(['generation', 'embeddable_type', 'embeddable_id', 'part'], 'semantica_part');
        });
        Schema::table('semantica_usage', function (Blueprint $table) {
            $table->boolean('estimated')->default(false);
        });
    }

    public function down(): void
    {
        if (DB::table('semantica_embeddings')->where('parts', '>', 1)->exists()) {
            throw new RuntimeException('Rebuild without chunking and clean up old generations before rollback.');
        }
        Schema::table('semantica_embeddings', function (Blueprint $table) {
            $table->dropUnique('semantica_part');
            $table->unique(['generation', 'embeddable_type', 'embeddable_id'], 'semantica_identity');
            $table->dropColumn(['part', 'parts']);
        });
        Schema::table('semantica_usage', fn (Blueprint $table) => $table->dropColumn('estimated'));
    }
};
