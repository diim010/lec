<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_price_lists', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64);
            $table->jsonb('name');
            $table->string('type', 12)->default('retail');
            $table->char('currency', 3);
            $table->string('tax_mode', 10)->default('inclusive');
            $table->foreignId('parent_id')->nullable()->constrained('pricing_price_lists')->restrictOnDelete();
            $table->boolean('auto_convert')->default(false);
            $table->jsonb('conversion')->nullable();
            $table->smallInteger('priority')->default(0);
            $table->timestampTz('valid_from')->nullable();
            $table->timestampTz('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['is_active', 'type', 'currency']);
        });
        DB::statement('CREATE UNIQUE INDEX pricing_price_lists_code_unique ON pricing_price_lists (lower(code)) WHERE deleted_at IS NULL');
        DB::statement('ALTER TABLE pricing_price_lists ADD CONSTRAINT pricing_price_lists_period_chk CHECK (valid_to IS NULL OR valid_from IS NULL OR valid_to > valid_from)');
        DB::statement('ALTER TABLE pricing_price_lists ADD CONSTRAINT pricing_price_lists_parent_chk CHECK (parent_id IS NULL OR parent_id <> id)');

        Schema::create('pricing_prices', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('price_list_id')->constrained('pricing_price_lists')->cascadeOnDelete();
            // Catalog variant, by id only: no cross-module foreign key (ADR-0001).
            $table->unsignedBigInteger('variant_id');
            $table->decimal('min_quantity', 18, 4)->default(1);
            $table->bigInteger('price_amount');
            $table->char('currency', 3);
            $table->bigInteger('compare_at_amount')->nullable();
            $table->timestampTz('valid_from')->nullable();
            $table->timestampTz('valid_to')->nullable();
            $table->timestampsTz();
            $table->index('variant_id');
            $table->index(['price_list_id', 'variant_id']);
        });
        DB::statement('ALTER TABLE pricing_prices ADD CONSTRAINT pricing_prices_amount_chk CHECK (price_amount >= 0 AND (compare_at_amount IS NULL OR compare_at_amount >= 0))');
        DB::statement('ALTER TABLE pricing_prices ADD CONSTRAINT pricing_prices_quantity_chk CHECK (min_quantity > 0)');
        DB::statement('ALTER TABLE pricing_prices ADD CONSTRAINT pricing_prices_period_chk CHECK (valid_to IS NULL OR valid_from IS NULL OR valid_to > valid_from)');
        DB::statement("ALTER TABLE pricing_prices ADD CONSTRAINT pricing_prices_no_overlap EXCLUDE USING gist (price_list_id WITH =, variant_id WITH =, min_quantity WITH =, tstzrange(valid_from, valid_to, '[)') WITH &&)");

        Schema::create('pricing_price_list_assignments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('price_list_id')->constrained('pricing_price_lists')->cascadeOnDelete();
            // Scope ids point to other modules (Localization, Customer, B2B): by id only.
            $table->unsignedBigInteger('channel_id')->nullable()->index();
            $table->unsignedBigInteger('customer_group_id')->nullable()->index();
            $table->unsignedBigInteger('customer_id')->nullable()->index();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->smallInteger('priority')->default(0);
            $table->timestampsTz();
            $table->index('price_list_id');
        });
        DB::statement('ALTER TABLE pricing_price_list_assignments ADD CONSTRAINT pricing_assignments_scope_chk CHECK (num_nonnulls(channel_id, customer_group_id, customer_id, company_id) >= 1)');
        DB::statement('CREATE UNIQUE INDEX pricing_assignments_scope_unique ON pricing_price_list_assignments (price_list_id, coalesce(channel_id, 0), coalesce(customer_group_id, 0), coalesce(customer_id, 0), coalesce(company_id, 0))');

        Schema::create('pricing_price_rules', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('price_list_id')->nullable()->constrained('pricing_price_lists')->cascadeOnDelete();
            $table->string('name');
            $table->jsonb('conditions')->default('{}');
            $table->jsonb('action')->default('{}');
            $table->smallInteger('priority')->default(0);
            $table->boolean('stop_processing')->default(false);
            $table->timestampTz('valid_from')->nullable();
            $table->timestampTz('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['price_list_id', 'is_active', 'priority']);
        });
        DB::statement('CREATE INDEX pricing_price_rules_conditions_gin ON pricing_price_rules USING gin (conditions jsonb_path_ops)');
        DB::statement('ALTER TABLE pricing_price_rules ADD CONSTRAINT pricing_price_rules_period_chk CHECK (valid_to IS NULL OR valid_from IS NULL OR valid_to > valid_from)');
    }

    public function down(): void
    {
        foreach (['pricing_price_rules', 'pricing_price_list_assignments', 'pricing_prices', 'pricing_price_lists'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
