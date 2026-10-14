<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loc_locales', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 10)->unique();
            $table->string('name', 100);
            $table->string('native_name', 100);
            $table->string('fallback_code', 10)->nullable();
            $table->boolean('is_rtl')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->smallInteger('sort')->default(0);
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX loc_locales_single_default ON loc_locales (is_default) WHERE is_default');

        Schema::create('loc_currencies', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->char('code', 3)->unique();
            $table->char('numeric_code', 3)->nullable();
            $table->jsonb('name');
            $table->string('symbol', 8);
            $table->smallInteger('decimals')->default(2);
            $table->string('rounding_mode', 12)->default('half_up');
            $table->integer('cash_rounding_step')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_base')->default(false);
            $table->smallInteger('sort')->default(0);
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE loc_currencies ADD CONSTRAINT loc_currencies_decimals_chk CHECK (decimals BETWEEN 0 AND 4)');
        DB::statement('CREATE UNIQUE INDEX loc_currencies_single_base ON loc_currencies (is_base) WHERE is_base');

        Schema::create('loc_exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->char('base_currency', 3);
            $table->char('quote_currency', 3);
            $table->decimal('rate', 18, 8);
            $table->string('source', 32)->default('manual');
            $table->timestampTz('valid_from');
            $table->timestampTz('fetched_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestampsTz();
            $table->unique(['base_currency', 'quote_currency', 'source', 'valid_from']);
        });
        DB::statement('CREATE INDEX loc_exchange_rates_lookup ON loc_exchange_rates (base_currency, quote_currency, valid_from DESC)');
        DB::statement('ALTER TABLE loc_exchange_rates ADD CONSTRAINT loc_exchange_rates_rate_chk CHECK (rate > 0 AND base_currency <> quote_currency)');

        Schema::create('loc_countries', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->char('code', 2)->unique();
            $table->char('iso3', 3)->nullable();
            $table->char('numeric_code', 3)->nullable();
            $table->jsonb('name');
            $table->string('phone_code', 8)->nullable();
            $table->char('currency_code', 3)->nullable();
            $table->boolean('is_eu')->default(false);
            $table->jsonb('address_format')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('loc_regions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->char('country_code', 2);
            $table->string('code', 10);
            $table->jsonb('name');
            $table->timestampsTz();
            $table->unique(['country_code', 'code']);
            $table->foreign('country_code')->references('code')->on('loc_countries')->restrictOnDelete()->cascadeOnUpdate();
        });

        Schema::create('loc_channels', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->string('type', 16)->default('storefront');
            $table->string('hostname')->nullable()->unique();
            $table->string('default_locale', 10);
            $table->jsonb('locales');
            $table->char('default_currency', 3);
            $table->jsonb('currencies');
            $table->string('tax_mode', 10)->default('inclusive');
            $table->string('tax_address_basis', 10)->default('shipping');
            $table->jsonb('country_codes')->default('[]');
            $table->jsonb('origin_address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->jsonb('settings')->default('{}');
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        DB::statement('CREATE UNIQUE INDEX loc_channels_single_default ON loc_channels (is_default) WHERE is_default AND deleted_at IS NULL');

        Schema::create('loc_units_of_measure', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 16)->unique();
            $table->jsonb('name');
            $table->jsonb('symbol');
            $table->string('dimension', 12)->default('count');
            $table->foreignId('base_unit_id')->nullable()->constrained('loc_units_of_measure')->restrictOnDelete();
            $table->decimal('factor', 20, 10)->default(1);
            $table->smallInteger('precision')->default(0);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        foreach (['loc_units_of_measure', 'loc_channels', 'loc_regions', 'loc_countries', 'loc_exchange_rates', 'loc_currencies', 'loc_locales'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
