<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Link a score object to the telemetry attribute that triggers it.
 *
 * NULL means the object has no robot trigger and can only be added manually
 * by the Chief Judge (e.g. "moved forward" while the encoder is not wired).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('score_objects', function (Blueprint $table) {
            $table->foreignId('telemetry_attribute_id')
                ->nullable()
                ->after('capability_tag_id')
                ->constrained()
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('score_objects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('telemetry_attribute_id');
        });
    }
};
