<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The iPhones that get push notifications, one row per sign-in. Because a row
 * hangs on the sign-in token, signing out, changing the password and deleting
 * the account all stop that phone's notifications too.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('push_devices')) {
            return;
        }

        $unsignedIds = $this->hasUnsignedIds('users');

        Schema::create('push_devices', function (Blueprint $table) use ($unsignedIds) {
            $table->increments('id');
            $unsignedIds ? $table->unsignedInteger('user_id') : $table->integer('user_id');
            $table->unsignedBigInteger('access_token_id')->unique();
            $table->string('token', 200)->unique();
            $table->string('environment', 10);
            $table->string('language', 2);
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('access_token_id')->references('id')->on('personal_access_tokens')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_devices');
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
