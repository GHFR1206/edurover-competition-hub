<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per physical event reported by a robot.
 *
 * The device only says what its sensor saw (`sensor` + `value`) and a
 * monotonic `device_seq`. Mapping that to a score object happens on the
 * server, so firmware never learns about points or challenge codes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achievement_events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('arena_id')->constrained()->cascadeOnDelete();
            $table->foreignId('score_object_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sensor', 32);
            $table->string('value', 32)->nullable();
            $table->unsignedSmallInteger('sequence')->nullable();
            $table->unsignedBigInteger('device_seq');
            $table->string('device_id', 64)->nullable();
            $table->unsignedBigInteger('occurred_ms')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('status', 16)->default('pending');
            $table->string('source', 16)->default('robot');
            $table->string('label', 120)->nullable();
            $table->json('payload')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('override_reason')->nullable();
            $table->timestamps();

            // QoS 1 redelivery must not duplicate a point.
            $table->unique(['run_id', 'device_seq']);
            // One instance per (run, object, sequence): a checkpoint cannot be
            // accepted twice. NULL sequences (manual entries) are exempt.
            $table->unique(['run_id', 'score_object_id', 'sequence']);
            $table->index(['run_id', 'status']);
            $table->index(['arena_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('achievement_events');
    }
};
