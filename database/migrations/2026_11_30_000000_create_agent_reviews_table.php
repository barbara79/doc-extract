<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('extraction_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status'); // 'completed', 'inconclusive', 'failed'
            $table->string('verdict')->nullable();
            $table->text('summary')->nullable();
            $table->json('suggested_changes')->nullable();
            $table->json('steps')->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->decimal('cost_usd', 10, 6)->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_reviews');
    }
};
