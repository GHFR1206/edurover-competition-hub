<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalog of telemetry attributes a robot can report.
 *
 * Nothing about sensors is hardcoded in PHP: an administrator adds a row here
 * (sensor + optional discrete value + label) and then picks it on a score
 * object. Adding a new sensor therefore needs no code change and no deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telemetry_attributes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('sensor', 32);            // color, line, encoder, ultrasonic, ...
            $table->string('value', 32)->nullable(); // yellow, black, null for scalar sensors
            $table->string('label', 120);            // shown to admins and judges
            $table->string('unit', 16)->nullable();  // cm, deg, ...
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            // One row per concrete (sensor, value) pair. MySQL allows multiple
            // NULLs in a unique index, so scalar sensors (value = null) can
            // still be added more than once; application code keeps them unique.
            $table->unique(['sensor', 'value']);
            $table->index(['sensor', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telemetry_attributes');
    }
};
