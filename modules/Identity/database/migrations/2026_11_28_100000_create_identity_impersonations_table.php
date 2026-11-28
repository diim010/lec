<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_impersonations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('actor_id')->constrained('users');
            $table->foreignId('target_id')->constrained('users');
            $table->string('source_panel');
            $table->string('target_panel');
            $table->string('guard');
            $table->string('session_id_hash');
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason')->nullable();
            $table->string('ip')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index('session_id_hash');
        });

        // SQLite/PostgreSQL support partial unique indexes; MySQL has to rely on the
        // application-level active-grant check because it cannot express WHERE here.
        if (in_array(Schema::getConnection()->getDriverName(), ['sqlite', 'pgsql'], true)) {
            DB::statement('CREATE UNIQUE INDEX identity_impersonations_target_session_unique
                ON identity_impersonations (target_id, session_id_hash) WHERE ended_at IS NULL');
        } else {
            Schema::table('identity_impersonations', function (Blueprint $table): void {
                $table->index(['target_id', 'session_id_hash'], 'identity_impersonations_target_session_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_impersonations');
    }
};
