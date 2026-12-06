<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_channels', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->string('platform', 32)->default('website');
            $table->string('status', 16)->default('draft');
            $table->string('timezone', 64)->default('UTC');
            $table->string('locale', 5)->default('en');
            $table->smallInteger('reach_factor')->default(100);
            $table->string('base_url', 2048)->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletesTz();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE social_channels ADD CONSTRAINT social_channels_platform_chk CHECK (platform IN ('website','telegram','vk','linkedin','x'))");
        DB::statement("ALTER TABLE social_channels ADD CONSTRAINT social_channels_status_chk CHECK (status IN ('draft','active','paused','disabled'))");
        DB::statement('ALTER TABLE social_channels ADD CONSTRAINT social_channels_reach_factor_chk CHECK (reach_factor BETWEEN 1 AND 1000)');

        Schema::create('social_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->string('goal', 32)->default('awareness');
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletesTz();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE social_campaigns ADD CONSTRAINT social_campaigns_goal_chk CHECK (goal IN ('awareness','engagement','traffic','conversion'))");

        Schema::create('social_audiences', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->jsonb('description')->default('{}');
            $table->string('locale', 5)->default('en');
            $table->jsonb('segment_codes')->default('[]');
            $table->jsonb('include_keywords')->default('[]');
            $table->jsonb('negative_keywords')->default('[]');
            $table->boolean('consent_required')->default(true);
            $table->unsignedInteger('estimated_size')->default(0);
            $table->boolean('is_active')->default(true);
            $table->softDeletesTz();
            $table->timestampsTz();
        });
        DB::statement('CREATE INDEX social_audiences_active_idx ON social_audiences (code) WHERE deleted_at IS NULL AND is_active = true');

        Schema::create('social_keywords', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('phrase', 150);
            $table->string('normalized', 150);
            $table->string('locale', 5)->default('en');
            $table->string('match_type', 16)->default('broad');
            $table->string('intent', 16)->default('include');
            $table->string('topic', 64)->nullable();
            $table->smallInteger('weight')->default(100);
            $table->unsignedInteger('usage_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['locale', 'normalized', 'match_type', 'intent'], 'social_keywords_identity_uq');
        });
        DB::statement("ALTER TABLE social_keywords ADD CONSTRAINT social_keywords_match_type_chk CHECK (match_type IN ('exact','phrase','broad'))");
        DB::statement("ALTER TABLE social_keywords ADD CONSTRAINT social_keywords_intent_chk CHECK (intent IN ('include','negative'))");
        DB::statement('ALTER TABLE social_keywords ADD CONSTRAINT social_keywords_weight_chk CHECK (weight BETWEEN 1 AND 1000)');
        DB::statement('CREATE INDEX social_keywords_lookup_idx ON social_keywords (locale, normalized) WHERE is_active = true');

        Schema::create('social_posts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('slug', 150)->unique();
            $table->foreignId('channel_id')->constrained('social_channels')->cascadeOnDelete();
            $table->string('campaign_code', 64)->nullable();
            $table->foreignId('audience_id')->nullable()->constrained('social_audiences')->nullOnDelete();
            $table->jsonb('title');
            $table->jsonb('caption')->default('{}');
            $table->jsonb('media')->default('[]');
            $table->string('link_url', 2048)->nullable();
            $table->string('utm_source', 64)->nullable();
            $table->string('utm_medium', 64)->nullable();
            $table->string('utm_campaign', 64)->nullable();
            $table->string('utm_term', 150)->nullable();
            $table->string('utm_content', 64)->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestampTz('scheduled_at')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->unsignedInteger('estimated_reach')->default(0);
            $table->unsignedInteger('actual_reach')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('engagements')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->string('approval_note', 500)->nullable();
            $table->string('published_external_id', 128)->nullable();
            $table->text('failure_reason')->nullable();
            $table->softDeletesTz();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE social_posts ADD CONSTRAINT social_posts_status_chk CHECK (status IN ('draft','review','approved','scheduled','publishing','published','failed','archived'))");
        DB::statement('CREATE INDEX social_posts_schedule_idx ON social_posts (status, scheduled_at) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX social_posts_campaign_idx ON social_posts (campaign_code) WHERE deleted_at IS NULL');

        Schema::create('social_post_keywords', function (Blueprint $table): void {
            $table->foreignId('post_id')->constrained('social_posts')->cascadeOnDelete();
            $table->foreignId('keyword_id')->constrained('social_keywords')->cascadeOnDelete();
            $table->smallInteger('position')->default(0);
            $table->primary(['post_id', 'keyword_id']);
        });

        Schema::create('social_articles', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('locale', 5)->default('en');
            $table->string('slug', 150);
            $table->jsonb('title');
            $table->jsonb('excerpt')->default('{}');
            $table->jsonb('body')->default('{}');
            $table->string('content_format', 16)->default('markdown');
            $table->jsonb('seo_title')->default('{}');
            $table->jsonb('seo_description')->default('{}');
            $table->string('canonical_url', 2048)->nullable();
            $table->string('cover_url', 2048)->nullable();
            $table->jsonb('related_product_ids')->default('[]');
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('author_id')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('allow_comments')->default(false);
            $table->smallInteger('reading_minutes')->default(0);
            $table->unsignedInteger('views_count')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('scheduled_at')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->softDeletesTz();
            $table->timestampsTz();

            $table->unique(['locale', 'slug'], 'social_articles_locale_slug_uq');
        });
        DB::statement("ALTER TABLE social_articles ADD CONSTRAINT social_articles_status_chk CHECK (status IN ('draft','review','approved','scheduled','published','archived'))");
        DB::statement("ALTER TABLE social_articles ADD CONSTRAINT social_articles_content_format_chk CHECK (content_format IN ('markdown','html'))");
        DB::statement('CREATE INDEX social_articles_publication_idx ON social_articles (status, published_at) WHERE deleted_at IS NULL');

        Schema::create('social_article_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('article_id')->constrained('social_articles')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->jsonb('title');
            $table->jsonb('excerpt')->default('{}');
            $table->jsonb('body')->default('{}');
            $table->jsonb('seo_title')->default('{}');
            $table->jsonb('seo_description')->default('{}');
            $table->unsignedBigInteger('editor_id')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestampsTz();

            $table->unique(['article_id', 'version'], 'social_article_revisions_version_uq');
        });

        Schema::create('social_article_keywords', function (Blueprint $table): void {
            $table->foreignId('article_id')->constrained('social_articles')->cascadeOnDelete();
            $table->foreignId('keyword_id')->constrained('social_keywords')->cascadeOnDelete();
            $table->smallInteger('position')->default(0);
            $table->primary(['article_id', 'keyword_id']);
        });

        Schema::create('social_links', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('slug', 64)->unique();
            $table->string('target_url', 2048);
            $table->foreignId('post_id')->nullable()->constrained('social_posts')->nullOnDelete();
            $table->foreignId('article_id')->nullable()->constrained('social_articles')->nullOnDelete();
            $table->jsonb('utm')->default('{}');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('social_click_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('link_id')->constrained('social_links')->cascadeOnDelete();
            $table->foreignId('keyword_id')->nullable()->constrained('social_keywords')->nullOnDelete();
            $table->string('click_key', 64);
            $table->timestampTz('occurred_at')->useCurrent();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['link_id', 'click_key'], 'social_click_events_dedup_uq');
        });
        DB::statement('CREATE INDEX social_click_events_recent_idx ON social_click_events (occurred_at)');

        Schema::create('social_reach_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_type', 16);
            $table->unsignedBigInteger('scope_id');
            $table->date('date');
            $table->unsignedInteger('reach')->nullable();
            $table->unsignedInteger('impressions')->nullable();
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('engagements')->nullable();
            $table->string('source', 32)->default('manual');
            $table->string('source_ref', 64)->default('');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['scope_type', 'scope_id', 'date', 'source', 'source_ref'], 'social_reach_snapshots_identity_uq');
        });
        DB::statement("ALTER TABLE social_reach_snapshots ADD CONSTRAINT social_reach_snapshots_scope_chk CHECK (scope_type IN ('channel','post','article','keyword'))");
        DB::statement('CREATE INDEX social_reach_snapshots_date_idx ON social_reach_snapshots (date)');

        Schema::create('social_publication_log', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('post_id')->constrained('social_posts')->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained('social_channels')->cascadeOnDelete();
            $table->jsonb('payload');
            $table->string('status', 20);
            $table->string('external_id', 128)->nullable();
            $table->text('error')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement("ALTER TABLE social_publication_log ADD CONSTRAINT social_publication_log_status_chk CHECK (status IN ('success','failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('social_publication_log');
        Schema::dropIfExists('social_reach_snapshots');
        Schema::dropIfExists('social_click_events');
        Schema::dropIfExists('social_links');
        Schema::dropIfExists('social_article_keywords');
        Schema::dropIfExists('social_article_revisions');
        Schema::dropIfExists('social_articles');
        Schema::dropIfExists('social_post_keywords');
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('social_keywords');
        Schema::dropIfExists('social_audiences');
        Schema::dropIfExists('social_campaigns');
        Schema::dropIfExists('social_channels');
    }
};
