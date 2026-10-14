<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_brands', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->jsonb('slug')->default('{}');
            $table->jsonb('description')->default('{}');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        Schema::create('catalog_categories', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('parent_id')->nullable()->constrained('catalog_categories')->restrictOnDelete();
            $table->string('path', 1024)->default('/');
            $table->smallInteger('depth')->default(0);
            $table->integer('position')->default(0);
            $table->jsonb('name');
            $table->jsonb('slug')->default('{}');
            $table->jsonb('description')->default('{}');
            $table->jsonb('meta')->default('{}');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['parent_id', 'position']);
        });
        DB::statement('CREATE INDEX catalog_categories_path_idx ON catalog_categories (path varchar_pattern_ops)');

        Schema::create('catalog_attribute_sets', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->timestampsTz();
        });

        Schema::create('catalog_attributes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->string('type', 16)->default('text');
            $table->string('unit_code', 16)->nullable();
            $table->boolean('is_translatable')->default(false);
            $table->boolean('is_filterable')->default(false);
            $table->boolean('is_searchable')->default(false);
            $table->boolean('is_comparable')->default(false);
            $table->jsonb('validation')->default('{}');
            $table->smallInteger('sort')->default(0);
            $table->timestampsTz();
        });

        Schema::create('catalog_attribute_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('attribute_id')->constrained('catalog_attributes')->cascadeOnDelete();
            $table->string('code', 64);
            $table->jsonb('label');
            $table->string('swatch', 64)->nullable();
            $table->smallInteger('sort')->default(0);
            $table->unique(['attribute_id', 'code']);
        });

        Schema::create('catalog_attribute_set_attributes', function (Blueprint $table): void {
            $table->foreignId('attribute_set_id')->constrained('catalog_attribute_sets')->cascadeOnDelete();
            $table->foreignId('attribute_id')->constrained('catalog_attributes')->cascadeOnDelete();
            $table->string('group_code', 64)->default('general');
            $table->boolean('is_required')->default(false);
            $table->smallInteger('sort')->default(0);
            $table->primary(['attribute_set_id', 'attribute_id']);
        });

        Schema::create('catalog_products', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('type', 16)->default('simple');
            $table->string('status', 12)->default('draft');
            $table->string('sku', 64);
            $table->jsonb('name');
            $table->jsonb('slug')->default('{}');
            $table->jsonb('short_description')->default('{}');
            $table->jsonb('description')->default('{}');
            $table->foreignId('brand_id')->nullable()->constrained('catalog_brands')->nullOnDelete();
            $table->foreignId('attribute_set_id')->nullable()->constrained('catalog_attribute_sets')->restrictOnDelete();
            $table->jsonb('attributes')->default('{}');
            $table->unsignedBigInteger('tax_class_id')->nullable()->index();
            $table->string('uom_code', 16)->default('pcs');
            $table->integer('weight_grams')->nullable();
            $table->jsonb('dimensions_mm')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->timestampTz('published_at')->nullable();
            $table->jsonb('meta')->default('{}');
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index('brand_id');
        });
        DB::statement('CREATE UNIQUE INDEX catalog_products_sku_unique ON catalog_products (upper(sku)) WHERE deleted_at IS NULL');
        DB::statement('CREATE INDEX catalog_products_attributes_gin ON catalog_products USING GIN (attributes jsonb_path_ops)');
        DB::statement('CREATE INDEX catalog_products_name_trgm ON catalog_products USING GIN ((name::text) gin_trgm_ops)');
        DB::statement('CREATE INDEX catalog_products_status_idx ON catalog_products (status, published_at) WHERE deleted_at IS NULL');

        Schema::create('catalog_product_categories', function (Blueprint $table): void {
            $table->foreignId('product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('catalog_categories')->cascadeOnDelete();
            $table->integer('position')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->primary(['product_id', 'category_id']);
            $table->index(['category_id', 'position']);
        });
        DB::statement('CREATE UNIQUE INDEX catalog_product_categories_primary ON catalog_product_categories (product_id) WHERE is_primary');

        Schema::create('catalog_product_variants', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->string('sku', 64);
            $table->char('combination_hash', 64);
            $table->boolean('is_default')->default(false);
            $table->jsonb('name')->default('{}');
            $table->string('barcode', 64)->nullable()->index();
            $table->jsonb('attributes')->default('{}');
            $table->integer('weight_grams')->nullable();
            $table->integer('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        DB::statement('CREATE UNIQUE INDEX catalog_variants_sku_unique ON catalog_product_variants (upper(sku)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX catalog_variants_combination_unique ON catalog_product_variants (product_id, combination_hash) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX catalog_variants_single_default ON catalog_product_variants (product_id) WHERE is_default AND deleted_at IS NULL');

        Schema::create('catalog_options', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->jsonb('help_text')->default('{}');
            $table->string('type', 12)->default('select');
            $table->jsonb('config')->default('{}');
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort')->default(0);
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        Schema::create('catalog_option_values', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('option_id')->constrained('catalog_options')->cascadeOnDelete();
            $table->string('code', 64);
            $table->jsonb('label');
            $table->string('swatch', 64)->nullable();
            $table->string('price_modifier_type', 8)->default('none');
            $table->decimal('price_modifier_percent', 7, 4)->nullable();
            $table->jsonb('price_modifier_amounts')->nullable();
            $table->integer('weight_modifier_grams')->default(0);
            $table->string('sku_suffix', 32)->nullable();
            $table->smallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->unique(['option_id', 'code']);
        });

        Schema::create('catalog_product_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->foreignId('option_id')->constrained('catalog_options')->restrictOnDelete();
            $table->boolean('is_required')->default(true);
            $table->boolean('affects_variant')->default(true);
            $table->smallInteger('position')->default(0);
            $table->unique(['product_id', 'option_id']);
        });

        Schema::create('catalog_product_option_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_option_id')->constrained('catalog_product_options')->cascadeOnDelete();
            $table->foreignId('option_value_id')->constrained('catalog_option_values')->restrictOnDelete();
            $table->string('price_modifier_type', 8)->nullable();
            $table->decimal('price_modifier_percent', 7, 4)->nullable();
            $table->jsonb('price_modifier_amounts')->nullable();
            $table->boolean('is_default')->default(false);
            $table->smallInteger('position')->default(0);
            $table->unique(['product_option_id', 'option_value_id']);
        });

        Schema::create('catalog_option_rules', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->string('type', 10);
            $table->jsonb('condition');
            $table->jsonb('target');
            $table->jsonb('message')->default('{}');
            $table->smallInteger('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['product_id', 'is_active']);
        });

        Schema::create('catalog_variant_option_values', function (Blueprint $table): void {
            $table->foreignId('variant_id')->constrained('catalog_product_variants')->cascadeOnDelete();
            $table->foreignId('option_id')->constrained('catalog_options')->restrictOnDelete();
            $table->foreignId('option_value_id')->constrained('catalog_option_values')->restrictOnDelete();
            $table->primary(['variant_id', 'option_id']);
            $table->index('option_value_id');
        });

        Schema::create('catalog_bundle_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bundle_product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('catalog_product_variants')->restrictOnDelete();
            $table->decimal('quantity', 18, 4)->default(1);
            $table->boolean('is_optional')->default(false);
            $table->smallInteger('position')->default(0);
            $table->unique(['bundle_product_id', 'variant_id']);
        });
    }

    public function down(): void
    {
        foreach ([
            'catalog_bundle_items', 'catalog_variant_option_values', 'catalog_option_rules', 'catalog_product_option_values',
            'catalog_product_options', 'catalog_option_values', 'catalog_options', 'catalog_product_variants',
            'catalog_product_categories', 'catalog_products', 'catalog_attribute_set_attributes', 'catalog_attribute_options',
            'catalog_attributes', 'catalog_attribute_sets', 'catalog_categories', 'catalog_brands',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
