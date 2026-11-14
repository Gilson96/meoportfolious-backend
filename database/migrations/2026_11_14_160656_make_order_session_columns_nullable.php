<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The session foreign keys null themselves when a session is deleted, so the columns must allow null.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('game_session_id')->nullable()->change();
            $table->uuid('shop_session_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('game_session_id')->nullable(false)->change();
            $table->uuid('shop_session_id')->nullable(false)->change();
        });
    }
};
