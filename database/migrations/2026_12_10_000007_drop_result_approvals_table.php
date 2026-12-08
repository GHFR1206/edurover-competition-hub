<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The per-judge approval chain is gone.
 *
 * Under the voting model the server computes one score per run from accepted
 * achievements, so there is nothing for the Chief Judge to approve per score.
 * `result_approvals` only ever recorded that retired maker-checker history, so
 * it is dropped here. The guard keeps a fresh install (where the table was
 * never created) working.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('result_approvals')) {
            Schema::drop('result_approvals');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('result_approvals')) {
            return;
        }

        Schema::create('result_approvals', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('score_id')->constrained('scores')->cascadeOnDelete();
            $table->foreignId('run_id')->constrained('runs')->cascadeOnDelete();
            $table->string('decision');
            $table->text('reason')->nullable();
            $table->foreignId('decided_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }
};
