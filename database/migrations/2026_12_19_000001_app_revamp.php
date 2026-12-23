<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comics', function (Blueprint $table) {
            // Set only when a sync removes a comic because its file vanished, so a later
            // sync can restore it without also restoring comics an admin chose to trash.
            $table->timestamp('missing_at')->nullable();
            $table->index(['is_hidden', 'is_personal', 'is_approved'], 'comics_visibility_index');
            $table->index('created_at');
        });

        Schema::table('comic_user', function (Blueprint $table) {
            $table->index(['user_id', 'updated_at']);
        });

        Schema::table('reading_logs', function (Blueprint $table) {
            $table->index(['user_id', 'date']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('daily_goal_minutes')->default(15);
        });
    }

    public function down(): void
    {
        Schema::table('comics', function (Blueprint $table) {
            $table->dropIndex('comics_visibility_index');
            $table->dropIndex(['created_at']);
            $table->dropColumn('missing_at');
        });
        Schema::table('comic_user', fn(Blueprint $table) => $table->dropIndex(['user_id', 'updated_at']));
        Schema::table('reading_logs', fn(Blueprint $table) => $table->dropIndex(['user_id', 'date']));
        Schema::table('users', fn(Blueprint $table) => $table->dropColumn('daily_goal_minutes'));
    }
};
