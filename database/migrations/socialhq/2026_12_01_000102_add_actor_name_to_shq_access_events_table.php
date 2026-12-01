<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Roles audit 2026-12-01 (R-27, OP-7): the access history keeps who made a
 * change by name as well as by id, since deleting that person empties
 * `actor_id`. Entries from before keep a null name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shq_access_events', function (Blueprint $table) {
            $table->string('actor_name')->nullable()->after('actor_id');
        });
    }

    public function down(): void
    {
        Schema::table('shq_access_events', function (Blueprint $table) {
            $table->dropColumn('actor_name');
        });
    }
};
