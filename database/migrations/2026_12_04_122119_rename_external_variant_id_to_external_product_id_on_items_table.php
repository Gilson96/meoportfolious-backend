<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The stored values were variant ids, so they are cleared and refilled by shopify:sync-products.
     */
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->renameColumn('external_variant_id', 'external_product_id');
        });

        DB::table('items')->update(['external_product_id' => null]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->renameColumn('external_product_id', 'external_variant_id');
        });

        DB::table('items')->update(['external_variant_id' => null]);
    }
};
