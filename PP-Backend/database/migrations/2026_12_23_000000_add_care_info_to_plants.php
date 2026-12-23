<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How to look after each plant, filled in from the admin panel. Everything is
 * optional: the app hides whatever is empty rather than guessing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('plants', 'watering')) {
            return;
        }

        Schema::table('plants', function (Blueprint $table) {
            $table->string('watering', 20)->nullable();
            $table->string('sunlight', 20)->nullable();
            $table->string('care_level', 20)->nullable();
            $table->string('watering_tip', 150)->nullable();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('plants', 'watering')) {
            Schema::table('plants', function (Blueprint $table) {
                $table->dropColumn(['watering', 'sunlight', 'care_level', 'watering_tip']);
            });
        }
    }
};
