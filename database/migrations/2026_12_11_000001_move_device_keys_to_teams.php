<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Device credentials belong to a team, not an arena.
 *
 * The sender is the team's own robot: it carries its WiFi module and reports
 * the colour checkpoints it drives over. An arena is only known after the heat
 * draw, so a per-arena key could never be flashed into a robot permanently and
 * could be used to report a finish for any team scheduled in that arena.
 *
 * The old `arena_devices` rows are dropped on purpose: they were bound to an
 * arena and cannot be re-scoped to a team without guessing. Keys are reissued
 * per team from the "Perangkat Tim" page after this migration runs.
 *
 * Timing confirmation: a device is no longer the final authority on an
 * official time. `timing_confirmed_at` marks a reading a human operator has
 * accepted (and possibly corrected), which is what standings use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('arenas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_device_id');
        });

        Schema::dropIfExists('arena_devices');

        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('username')->unique();
            $table->char('api_key_hash', 64)->nullable()->unique();
            $table->string('api_key_prefix', 16)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_auth_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['team_id', 'revoked_at']);
        });

        Schema::table('runs', function (Blueprint $table) {
            // A human accepted the device reading (or typed the time). Until
            // this is set the run is finished but has no official time.
            $table->timestamp('timing_confirmed_at')->nullable()->after('timing_source');
            $table->foreignId('timing_confirmed_by')->nullable()->after('timing_confirmed_at')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('telemetry_events', function (Blueprint $table) {
            // Telemetry can arrive without a run (between heats). The team is
            // still known from the API key, so the trail stays attributable.
            $table->foreignId('team_id')->nullable()->after('arena_id')
                ->constrained()->nullOnDelete();
        });

        Schema::table('achievement_events', function (Blueprint $table) {
            // One team key may be shared by two robots, each with its own
            // sequence counter, so the dedupe key must include the robot label.
            $table->dropUnique(['run_id', 'device_seq']);
            $table->unique(['run_id', 'device_id', 'device_seq']);
        });
    }

    public function down(): void
    {
        Schema::table('achievement_events', function (Blueprint $table) {
            $table->dropUnique(['run_id', 'device_id', 'device_seq']);
            $table->unique(['run_id', 'device_seq']);
        });

        Schema::table('telemetry_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('team_id');
        });

        Schema::table('runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('timing_confirmed_by');
            $table->dropColumn('timing_confirmed_at');
        });

        Schema::dropIfExists('devices');

        Schema::create('arena_devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('arena_id')->constrained('arenas')->cascadeOnDelete();
            $table->string('name');
            $table->string('username')->unique();
            $table->char('api_key_hash', 64)->nullable()->unique();
            $table->string('api_key_prefix', 16)->nullable();
            $table->string('password_hash')->nullable();
            $table->string('password_prefix', 24)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_auth_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['arena_id', 'revoked_at']);
        });

        Schema::table('arenas', function (Blueprint $table) {
            $table->foreignId('active_device_id')->nullable()->after('event_id')
                ->constrained('arena_devices')->nullOnDelete();
        });
    }
};
