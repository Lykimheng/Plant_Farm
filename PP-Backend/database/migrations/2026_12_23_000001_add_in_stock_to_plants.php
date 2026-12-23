<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A sold-out plant stays in the app but can't be ordered. Everything starts in stock. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('plants', 'in_stock')) {
            return;
        }

        Schema::table('plants', function (Blueprint $table) {
            $table->boolean('in_stock')->default(true);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('plants', 'in_stock')) {
            Schema::table('plants', function (Blueprint $table) {
                $table->dropColumn('in_stock');
            });
        }
    }
};
