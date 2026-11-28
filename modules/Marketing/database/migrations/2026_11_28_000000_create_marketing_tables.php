<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mkt_promotions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->string('status', 16)->default('scheduled');
            $table->smallInteger('priority')->default(0);
            $table->string('match_mode', 8)->default('all');
            $table->jsonb('conditions')->default('[]');
            $table->jsonb('actions')->default('[]');
            $table->boolean('is_stackable')->default(false);
            $table->boolean('stop_further_rules')->default(false);
            $table->timestampTz('valid_from')->nullable();
            $table->timestampTz('valid_to')->nullable();
            $table->softDeletesTz();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE mkt_promotions ADD CONSTRAINT mkt_promotions_status_chk CHECK (status IN ('scheduled','active','paused','expired'))");
        DB::statement("ALTER TABLE mkt_promotions ADD CONSTRAINT mkt_promotions_match_mode_chk CHECK (match_mode IN ('all','any'))");
        DB::statement('CREATE INDEX mkt_promotions_active_idx ON mkt_promotions (status, priority) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX mkt_promotions_conditions_gin ON mkt_promotions USING GIN (conditions jsonb_path_ops)');

        Schema::create('mkt_segments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->jsonb('conditions')->default('[]');
            $table->boolean('is_active')->default(true);
            $table->softDeletesTz();
            $table->timestampsTz();
        });
        DB::statement('CREATE INDEX mkt_segments_conditions_gin ON mkt_segments USING GIN (conditions jsonb_path_ops)');

        Schema::create('mkt_segment_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('segment_id')->constrained('mkt_segments')->cascadeOnDelete();
            // Customer id by value only: cross-module reference (ADR-0001).
            $table->unsignedBigInteger('customer_id');
            $table->timestampTz('joined_at')->useCurrent();

            $table->unique(['segment_id', 'customer_id']);
        });
        DB::statement('CREATE INDEX mkt_segment_members_customer_idx ON mkt_segment_members (customer_id)');

        Schema::create('mkt_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            // Social channels live in SocialPromotion; link by campaign_id, no FK (ADR-0001).
            $table->string('channel', 32)->default('onsite');
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletesTz();
            $table->timestampsTz();
        });

        Schema::create('mkt_campaign_promotions', function (Blueprint $table): void {
            $table->foreignId('campaign_id')->constrained('mkt_campaigns')->cascadeOnDelete();
            $table->foreignId('promotion_id')->constrained('mkt_promotions')->cascadeOnDelete();

            $table->primary(['campaign_id', 'promotion_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mkt_campaign_promotions');
        Schema::dropIfExists('mkt_campaigns');
        Schema::dropIfExists('mkt_segment_members');
        Schema::dropIfExists('mkt_segments');
        Schema::dropIfExists('mkt_promotions');
    }
};
