<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets customers flag a review for the admins and stop seeing a reviewer
 * altogether. Both go when the account or the review they point at is deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        $unsigned = $this->usersHaveUnsignedIds();

        $userId = fn (Blueprint $table, string $column) => $unsigned
            ? $table->unsignedInteger($column)
            : $table->integer($column);

        if (! Schema::hasTable('review_reports')) {
            Schema::create('review_reports', function (Blueprint $table) use ($userId) {
                $table->increments('id');
                $table->unsignedInteger('review_id');
                $userId($table, 'user_id');
                $table->string('reason', 20);
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('review_id')->references('id')->on('reviews')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();

                // one report per person per review — reporting again updates the reason
                $table->unique(['review_id', 'user_id']);
            });
        }

        if (! Schema::hasTable('user_blocks')) {
            Schema::create('user_blocks', function (Blueprint $table) use ($userId) {
                $table->increments('id');
                $userId($table, 'user_id');
                $userId($table, 'blocked_user_id');
                $table->timestamp('created_at')->useCurrent();

                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('blocked_user_id')->references('id')->on('users')->cascadeOnDelete();

                $table->unique(['user_id', 'blocked_user_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_blocks');
        Schema::dropIfExists('review_reports');
    }

    /** Same check as the reviews migration: carried-over databases have signed ids. */
    private function usersHaveUnsignedIds(): bool
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return true;
        }

        $column = DB::selectOne(
            'SELECT COLUMN_TYPE AS type FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['users', 'id']
        );

        return $column !== null && str_contains(strtolower($column->type), 'unsigned');
    }
};
