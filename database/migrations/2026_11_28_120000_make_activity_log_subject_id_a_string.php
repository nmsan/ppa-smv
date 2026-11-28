<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Members, contributions, supporters, events and content entries use ULID keys,
 * but the activity log's subject_id was created as an integer. SQLite stores the
 * ULIDs anyway; MySQL in strict mode rejects them, so every logged change would
 * fail. Users (the causers) keep integer ids.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->string('subject_id', 36)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('activity_log', function (Blueprint $table) {
            $table->unsignedBigInteger('subject_id')->nullable()->change();
        });
    }
};
