<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The create_orders_table migration gained payload, the timestamps and the unique
     * external_order_id after it had already run on some databases. Add whatever is missing;
     * on a database created from the current migration this does nothing.
     */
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

    /**
     * Nothing to reverse: where this added the columns they now belong to the table as
     * create_orders_table defines it, and on any other database it changed nothing.
     */
    public function down(): void
    {
        //
    }
};
