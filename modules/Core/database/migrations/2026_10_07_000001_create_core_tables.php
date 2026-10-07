<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('core_sequences', function (Blueprint $table): void {
            $table->string('name', 64)->primary();
            $table->string('prefix', 16)->default('');
            $table->string('pattern', 64)->default('{prefix}-{Y}-{seq:6}');
            $table->unsignedBigInteger('next_value')->default(1);
            $table->string('reset_period', 8)->default('yearly');
            $table->string('period_key', 8)->nullable();
            $table->timestampTz('updated_at')->nullable();
        });

        Schema::create('core_outbox_messages', function (Blueprint $table): void {
            $table->id();
            $table->char('message_id', 26)->unique();
            $table->string('name', 150);
            $table->smallInteger('version')->default(1);
            $table->string('aggregate_type', 100);
            $table->unsignedBigInteger('aggregate_id');
            $table->char('aggregate_ulid', 26)->nullable();
            $table->jsonb('payload');
            $table->timestampTz('occurred_at');
            $table->timestampTz('available_at')->useCurrent();
            $table->timestampTz('published_at')->nullable()->index();
            $table->smallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->index(['aggregate_type', 'aggregate_id']);
        });
        DB::statement('CREATE INDEX core_outbox_unpublished_idx ON core_outbox_messages (id) WHERE published_at IS NULL');

        Schema::create('core_inbox', function (Blueprint $table): void {
            $table->string('consumer', 150);
            $table->char('message_id', 26);
            $table->timestampTz('processed_at')->useCurrent()->index();
            $table->primary(['consumer', 'message_id']);
        });

        Schema::create('core_webhook_endpoints', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 150);
            $table->string('url', 2048);
            $table->text('secret');
            $table->jsonb('events');
            $table->boolean('is_active')->default(true)->index();
            $table->integer('consecutive_failures')->default(0);
            $table->string('disabled_reason')->nullable();
            $table->timestampTz('last_success_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        DB::statement('CREATE INDEX core_webhook_endpoints_events_gin ON core_webhook_endpoints USING GIN (events jsonb_path_ops)');

        Schema::create('core_webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('endpoint_id')->constrained('core_webhook_endpoints')->cascadeOnDelete();
            $table->char('message_id', 26);
            $table->string('event', 150);
            $table->jsonb('payload');
            $table->string('status', 16)->default('pending');
            $table->smallInteger('attempts')->default(0);
            $table->timestampTz('next_attempt_at')->nullable();
            $table->smallInteger('response_status')->nullable();
            $table->text('response_body')->nullable();
            $table->integer('duration_ms')->nullable();
            $table->timestampsTz();
            $table->unique(['endpoint_id', 'message_id']);
            $table->index(['status', 'next_attempt_at']);
            $table->index('created_at');
        });

        Schema::create('core_custom_field_definitions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('entity', 100);
            $table->string('key', 64);
            $table->jsonb('label');
            $table->string('type', 16);
            $table->jsonb('options')->nullable();
            $table->jsonb('rules')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('is_filterable')->default(false);
            $table->boolean('show_in_api')->default(true);
            $table->smallInteger('sort')->default(0);
            $table->timestampsTz();
            $table->unique(['entity', 'key']);
        });

        Schema::create('core_slugs', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type', 64);
            $table->unsignedBigInteger('entity_id');
            $table->string('locale', 10);
            $table->string('slug');
            $table->timestampsTz();
            $table->unique(['entity_type', 'locale', 'slug']);
            $table->unique(['entity_type', 'entity_id', 'locale']);
        });
    }

    public function down(): void
    {
        foreach (['core_slugs', 'core_custom_field_definitions', 'core_webhook_deliveries', 'core_webhook_endpoints', 'core_inbox', 'core_outbox_messages', 'core_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
