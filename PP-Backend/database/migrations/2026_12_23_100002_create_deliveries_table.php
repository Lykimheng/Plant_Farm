<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per order once the shop says it's ready to go out. Nobody's name is
 * on it until a driver accepts.
 *
 * A finished delivery outlives both accounts: `driver_name` still says who
 * brought it after the driver leaves, and a customer deleting their account
 * doesn't wipe cash the driver has yet to hand in.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('deliveries')) {
            return;
        }

        $reference = fn (Blueprint $table, string $column, string $parent) => $this->hasUnsignedIds($parent)
            ? $table->unsignedInteger($column)
            : $table->integer($column);

        Schema::create('deliveries', function (Blueprint $table) use ($reference) {
            $table->increments('id');
            $reference($table, 'order_id', 'orders')->nullable()->unique();
            $reference($table, 'driver_id', 'users')->nullable();
            $table->string('driver_name', 100)->nullable();
            $table->string('status', 10)->default('ready')->index();
            $table->dateTime('ready_at');
            $table->dateTime('accepted_at')->nullable();
            $table->dateTime('picked_up_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->string('failure_reason')->nullable();
            $table->string('photo')->nullable();
            $table->decimal('cash_collected', 10, 2)->nullable();
            $table->dateTime('cash_handed_in_at')->nullable();

            $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
            $table->foreign('driver_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deliveries');
    }

    /** Same check as the reviews migration: carried-over databases have signed ids. */
    private function hasUnsignedIds(string $table): bool
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return true;
        }

        $column = DB::selectOne(
            'SELECT COLUMN_TYPE AS type FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, 'id']
        );

        return $column !== null && str_contains(strtolower($column->type), 'unsigned');
    }
};
