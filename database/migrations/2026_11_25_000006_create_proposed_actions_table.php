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
        Schema::create('proposed_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('signal_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('priority');
            $table->string('summary');
            $table->text('reasoning');
            $table->string('action_type');
            // The AI's original draft is kept unchanged; a human's edited version goes in final_message.
            $table->text('draft_message')->nullable();
            $table->text('final_message')->nullable();
            // Set by ApprovalPolicy (plain PHP), never by the AI.
            $table->boolean('requires_approval')->default(true);
            $table->string('status')->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proposed_actions');
    }
};
