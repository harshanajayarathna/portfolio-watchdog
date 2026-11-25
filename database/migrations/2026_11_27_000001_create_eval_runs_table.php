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
        Schema::create('eval_runs', function (Blueprint $table) {
            $table->id();
            // What was tested: lets you compare prompt versions and models over time.
            $table->string('model');
            $table->string('prompt_version');
            $table->unsignedSmallInteger('repeat')->default(1);
            // Set when only some scenarios were run (--only), so partial runs aren't compared with full ones.
            $table->string('only')->nullable();
            $table->unsignedSmallInteger('scenarios_total');
            $table->unsignedSmallInteger('scenarios_passed');
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('output_tokens');
            $table->decimal('cost_estimate', 10, 4);
            $table->unsignedInteger('duration_ms');
            // Per scenario: each check, the AI's output, tokens and consistency across repeats.
            $table->json('results');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('eval_runs');
    }
};
