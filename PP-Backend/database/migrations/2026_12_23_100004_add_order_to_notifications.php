<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which order a notification is about, so the app can open it.
 *
 * Of the older notifications only two name their order in the text. The others
 * stay without one, because guessing could open the wrong order.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('notifications', 'order_id')) {
            $unsigned = $this->hasUnsignedIds('orders');

            Schema::table('notifications', function (Blueprint $table) use ($unsigned) {
                $column = $unsigned ? $table->unsignedInteger('order_id') : $table->integer('order_id');
                $column->nullable()->after('user_id');

                $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
            });
        }

        DB::table('orders')->orderBy('id')->each(function (object $order) {
            DB::table('notifications')
                ->where('user_id', $order->user_id)
                ->whereIn('message', [
                    "Your order #{$order->order_number} is pending confirmation.",
                    "We received your payment for order #{$order->order_number}.",
                ])
                ->update(['order_id' => $order->id]);
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropForeign(['order_id']);
            $table->dropColumn('order_id');
        });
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
