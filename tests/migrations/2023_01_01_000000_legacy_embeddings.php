<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('embeddings', function (Blueprint $table) {
            $table->id();
            $table->morphs('embeddable'); // embeddable_type, embeddable_id
            $table->json('embedding'); // vector as JSON array
            $table->json('metadata')->nullable(); // additional data like model used, etc.
            $table->timestamps();

            // Indexes for performance and security
            $table->index(['embeddable_type', 'embeddable_id'], 'embeddings_morph_index');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('embeddings');
    }
};
