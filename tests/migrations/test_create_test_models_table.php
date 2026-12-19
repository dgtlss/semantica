<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->text('content');
            $table->timestamps();
        });
        Schema::create('test_models', function (Blueprint $table) {
            $table->id();
            $table->string('content');
            $table->timestamps();
            $table->softDeletes();
            $table->integer('tenant')->default(1);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
        Schema::dropIfExists('test_models');
    }
};
