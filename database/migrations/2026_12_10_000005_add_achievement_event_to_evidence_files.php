<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Evidence now belongs to an achievement event and the judge who uploaded it,
 * instead of to a per-judge score line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evidence_files', function (Blueprint $table) {
            $table->foreignId('achievement_event_id')
                ->nullable()
                ->after('score_line_id')
                ->constrained()
                ->cascadeOnDelete();

            // One photo per judge per achievement. MySQL treats NULLs as
            // distinct, so legacy rows (achievement_event_id = null) are fine.
            $table->unique(['achievement_event_id', 'uploaded_by'], 'evidence_event_judge_unique');
        });
    }

    public function down(): void
    {
        Schema::table('evidence_files', function (Blueprint $table) {
            $table->dropUnique('evidence_event_judge_unique');
            $table->dropConstrainedForeignId('achievement_event_id');
        });
    }
};
