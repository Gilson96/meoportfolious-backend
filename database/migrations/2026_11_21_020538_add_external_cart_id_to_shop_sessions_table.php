<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('shop_sessions', function (Blueprint $table) {
            $table->string('external_cart_id')->nullable()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shop_sessions', function (Blueprint $table) {
            $table->dropIndex(['external_cart_id']);
            $table->dropColumn('external_cart_id');
        });
    }
};
