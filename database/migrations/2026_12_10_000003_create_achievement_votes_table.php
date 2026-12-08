<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One vote per judge per achievement event.
 *
 * A judge may vote at most once; the panel majority decides the event.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('achievement_votes', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('achievement_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('judge_id')->constrained('users')->cascadeOnDelete();
            $table->string('decision', 8); // approve | reject
            $table->text('notes')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['achievement_event_id', 'judge_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('achievement_votes');
    }
};
