<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Campaign reach is a first-class reporting scope in the admin panel and the
     * API, but the original check constraint only allowed the other four scopes.
     * Snapshot ingestion for a campaign therefore failed at the database level.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE social_reach_snapshots DROP CONSTRAINT social_reach_snapshots_scope_chk');
        DB::statement("ALTER TABLE social_reach_snapshots ADD CONSTRAINT social_reach_snapshots_scope_chk CHECK (scope_type IN ('channel','post','article','keyword','campaign'))");
    }

    public function down(): void
    {
        DB::table('social_reach_snapshots')->where('scope_type', 'campaign')->delete();

        DB::statement('ALTER TABLE social_reach_snapshots DROP CONSTRAINT social_reach_snapshots_scope_chk');
        DB::statement("ALTER TABLE social_reach_snapshots ADD CONSTRAINT social_reach_snapshots_scope_chk CHECK (scope_type IN ('channel','post','article','keyword'))");
    }
};
