<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('arena_devices', function (Blueprint $table) {
            // API key for the HTTP transport. Only the SHA-256 hash is stored,
            // so a database leak cannot be replayed against the API. SHA-256
            // (not bcrypt) is deliberate: a timing device sends several events
            // per run and bcrypt would add ~350 ms to every request.
            $table->char('api_key_hash', 64)->nullable()->unique()->after('username');
            $table->string('api_key_prefix', 16)->nullable()->after('api_key_hash');
        });

        Schema::table('arena_devices', function (Blueprint $table) {
            // The MQTT broker password is no longer used. The columns are kept
            // (and made nullable) so existing rows are not destroyed.
            $table->string('password_hash')->nullable()->change();
            $table->string('password_prefix', 24)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('arena_devices', function (Blueprint $table) {
            $table->dropUnique(['api_key_hash']);
            $table->dropColumn(['api_key_hash', 'api_key_prefix']);
        });

        Schema::table('arena_devices', function (Blueprint $table) {
            $table->string('password_hash')->nullable(false)->change();
            $table->string('password_prefix', 24)->nullable(false)->change();
        });
    }
};
