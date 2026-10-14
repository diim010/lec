<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cust_customer_groups', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->boolean('is_b2b')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX cust_customer_groups_single_default ON cust_customer_groups (is_default) WHERE is_default');

        Schema::create('cust_customers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            // Identity user, by id only: no cross-module foreign key (ADR-0001).
            $table->unsignedBigInteger('user_id')->nullable();
            $table->foreignId('group_id')->constrained('cust_customer_groups')->restrictOnDelete();
            $table->string('type', 10)->default('person');
            $table->string('email', 255);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('phone', 32)->nullable();
            $table->string('locale', 10)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('tax_id', 32)->nullable();
            $table->date('birth_date')->nullable();
            $table->boolean('accepts_marketing')->default(false);
            $table->timestampTz('marketing_consent_at')->nullable();
            $table->timestampTz('anonymized_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('group_id');
        });
        DB::statement("ALTER TABLE cust_customers ADD CONSTRAINT cust_customers_type_chk CHECK (type IN ('person', 'business'))");
        DB::statement('CREATE UNIQUE INDEX cust_customers_user_unique ON cust_customers (user_id) WHERE user_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX cust_customers_email_unique ON cust_customers (lower(email)) WHERE deleted_at IS NULL');
        DB::statement("CREATE INDEX cust_customers_search_trgm ON cust_customers USING GIN ((first_name || ' ' || last_name || ' ' || email) gin_trgm_ops)");

        Schema::create('cust_addresses', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('customer_id')->constrained('cust_customers')->cascadeOnDelete();
            $table->string('label', 64)->nullable();
            $table->string('first_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('company', 255)->nullable();
            $table->string('line1', 255)->nullable();
            $table->string('line2', 255)->nullable();
            $table->string('city', 128)->nullable();
            $table->string('region_code', 10)->nullable();
            $table->string('postcode', 16)->nullable();
            $table->char('country_code', 2);
            $table->string('phone', 32)->nullable();
            $table->string('tax_id', 32)->nullable();
            $table->boolean('is_default_billing')->default(false);
            $table->boolean('is_default_shipping')->default(false);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('customer_id');
        });
        DB::statement('CREATE UNIQUE INDEX cust_addresses_default_billing ON cust_addresses (customer_id) WHERE is_default_billing AND deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX cust_addresses_default_shipping ON cust_addresses (customer_id) WHERE is_default_shipping AND deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('cust_addresses');
        Schema::dropIfExists('cust_customers');
        Schema::dropIfExists('cust_customer_groups');
    }
};
