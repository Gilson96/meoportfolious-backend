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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained('shops');
            $table->string('external_order_id')->unique();
            $table->foreignUuid('game_session_id')->nullable()->constrained('game_sessions')->nullOnDelete();
            $table->foreignUuid('shop_session_id')->nullable()->constrained('shop_sessions')->nullOnDelete();
            $table->integer('total');
            $table->json('payload');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
