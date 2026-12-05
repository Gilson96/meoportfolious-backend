<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('shop_sessions', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('closed_at');
        });

        DB::table('shop_sessions')->whereNull('closed_at')->update(['expires_at' => now()->addHour()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('shop_sessions', function (Blueprint $table) {
            $table->dropColumn('expires_at');
        });
    }
};
