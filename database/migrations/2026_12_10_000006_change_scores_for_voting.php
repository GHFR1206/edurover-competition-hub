<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Turns `scores` from "one row per judge" into "one row per run".
 *
 * Under the voting model the total is computed by the server from accepted
 * achievement events, so a score no longer belongs to a judge. `judge_id`
 * becomes nullable (the author is the system) and uniqueness moves from
 * `(run_id, judge_id, version)` to `(run_id, version)`.
 *
 * The Chief Judge's override is stored beside the computed total, never on
 * top of it: `total` stays the arithmetic result, `override_total` is the
 * human decision, and `override_reason` is mandatory whenever it is used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scores', function (Blueprint $table) {
            // Idempotency now lives on achievement_events.device_seq; the
            // per-judge key has no meaning once there is one score per run.
            $table->dropUnique('scores_run_id_judge_id_idempotency_key_unique');
            $table->dropUnique('scores_run_id_judge_id_version_unique');

            $table->unique(['run_id', 'version'], 'scores_run_version_unique');

            $table->string('source', 16)->default('voting')->after('status');
            $table->integer('override_total')->nullable()->after('total');
            $table->text('override_reason')->nullable()->after('override_total');
            $table->foreignId('override_by')->nullable()->after('override_reason')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('override_at')->nullable()->after('override_by');
        });

        Schema::table('scores', function (Blueprint $table) {
            $table->foreignId('judge_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('scores', function (Blueprint $table) {
            $table->dropForeign(['override_by']);
            $table->dropColumn(['source', 'override_total', 'override_reason', 'override_by', 'override_at']);
            $table->dropUnique('scores_run_version_unique');
            $table->unique(['run_id', 'judge_id', 'version']);
            $table->unique(['run_id', 'judge_id', 'idempotency_key']);
        });
    }
};
