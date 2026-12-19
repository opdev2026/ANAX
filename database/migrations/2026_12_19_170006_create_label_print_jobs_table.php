<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_print_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('type')->nullable();
            $table->nullableMorphs('printable');
            $table->integer('copies')->nullable()->default(1);
            $table->string('printer')->nullable();
            $table->json('payload')->nullable();
            $table->string('status')->nullable()->default('queued');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_print_jobs');
    }
};
