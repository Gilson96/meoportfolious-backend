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
        Schema::dropIfExists('bigcommerce_installs');
        Schema::dropIfExists('woo_commerce_installs');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('bigcommerce_installs', function (Blueprint $table) {
            $table->id();
            $table->string('store_hash')->unique();
            $table->text('access_token');
            $table->text('scopes');
            $table->foreignId('shop_id')->nullable()->constrained('shops')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('woo_commerce_installs', function (Blueprint $table) {
            $table->id();
            $table->string('store_url')->unique();
            $table->string('connect_nonce')->nullable();
            $table->text('consumer_key')->nullable();
            $table->text('consumer_secret')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->foreignId('shop_id')->nullable()->constrained('shops')->nullOnDelete();
            $table->timestamps();
        });
    }
};
