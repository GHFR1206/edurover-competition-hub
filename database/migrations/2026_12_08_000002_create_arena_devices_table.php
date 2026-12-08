<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One credential per arena timing device (ESP32). The broker asks the
        // app whether a username/password pair is valid, so keys can be issued
        // and revoked from the web UI without touching broker files.
        Schema::create('arena_devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('arena_id')->constrained('arenas')->cascadeOnDelete();
            $table->string('name');
            $table->string('username')->unique();
            $table->string('password_hash');
            $table->string('password_prefix', 24);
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

        Schema::table('telemetry_events', function (Blueprint $table) {
            $table->foreignId('arena_id')->nullable()->after('run_id')
                ->constrained('arenas')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('telemetry_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('arena_id');
        });

        Schema::table('arenas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('active_device_id');
        });

        Schema::dropIfExists('arena_devices');
    }
};
