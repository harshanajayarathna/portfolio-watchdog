<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An issue can now have up to two proposed actions (e.g. text the tenant AND email the owner).
 *
 * The AI's judgement (priority, summary, reasoning) describes the issue, so it moves to
 * signals. Each proposed_actions row is one thing a human approves, edits or dismisses.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('signals', function (Blueprint $table) {
            $table->string('priority')->nullable();
            $table->string('summary')->nullable();
            $table->text('reasoning')->nullable();
        });

        Schema::table('proposed_actions', function (Blueprint $table) {
            $table->dropUnique(['signal_id']);
            $table->dropColumn(['priority', 'summary', 'reasoning']);
            // 1 = the main action, 2 = the optional second one.
            $table->unsignedTinyInteger('position')->default(1);
            $table->unique(['signal_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('proposed_actions', function (Blueprint $table) {
            $table->dropUnique(['signal_id', 'position']);
            $table->dropColumn('position');
            $table->string('priority')->default('medium');
            $table->string('summary')->default('');
            $table->text('reasoning')->default('');
            $table->unique('signal_id');
        });

        Schema::table('signals', function (Blueprint $table) {
            $table->dropColumn(['priority', 'summary', 'reasoning']);
        });
    }
};
