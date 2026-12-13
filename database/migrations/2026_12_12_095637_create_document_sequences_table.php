<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('document_type')->nullable()->unique();
            $table->string('prefix')->nullable();
            $table->unsignedBigInteger('next_number')->nullable()->default(1);
            $table->unsignedTinyInteger('padding')->nullable()->default(6);
            $table->boolean('reset_yearly')->nullable()->default(true);
            $table->unsignedSmallInteger('current_year')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
