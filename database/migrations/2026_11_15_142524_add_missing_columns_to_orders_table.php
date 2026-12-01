<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $missingPayload = ! Schema::hasColumn('orders', 'payload');
        $missingTimestamps = ! Schema::hasColumn('orders', 'created_at');
        $missingUnique = ! Schema::hasIndex('orders', ['external_order_id'], 'unique');

        Schema::table('orders', function (Blueprint $table) use ($missingPayload, $missingTimestamps, $missingUnique) {
            if ($missingPayload) {
                // nullable: a NOT NULL column cannot be added to an existing SQLite table without a default
                $table->json('payload')->nullable();
            }

            if ($missingTimestamps) {
                $table->timestamps();
            }

            if ($missingUnique) {
                $table->unique('external_order_id');
            }
        });
    }

    public function down(): void
    {
        //
    }
};
