<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a driver needs to find the customer. All nullable: orders placed before
 * this never recorded any of it, and an address that can't be found on a map
 * has no location.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('orders', 'contact_phone')) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->string('contact_phone', 20)->nullable();
            $table->string('delivery_notes', 500)->nullable();
            $table->string('delivery_option', 10)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['contact_phone', 'delivery_notes', 'delivery_option', 'latitude', 'longitude']);
        });
    }
};
