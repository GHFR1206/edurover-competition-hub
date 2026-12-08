<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Arena devices authenticate against the MQTT broker now, so the per-arena
     * Sanctum service account and its token timestamp are dead columns.
     */
    public function up(): void
    {
        Schema::table('arenas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('api_user_id');
            $table->dropColumn('token_issued_at');
        });
    }

    public function down(): void
    {
        Schema::table('arenas', function (Blueprint $table) {
            $table->foreignId('api_user_id')->nullable()->after('event_id')
                ->constrained('users')->nullOnDelete();
            $table->timestamp('token_issued_at')->nullable()->after('api_user_id');
        });
    }
};
