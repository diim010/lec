<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_zones', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->smallInteger('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('tax_zone_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('zone_id')->constrained('tax_zones')->cascadeOnDelete();
            $table->char('country_code', 2);
            $table->string('region_code', 10)->nullable();
            $table->string('postcode_pattern', 64)->nullable();
            $table->timestampsTz();
            $table->index(['country_code', 'region_code']);
        });

        Schema::create('tax_classes', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 32)->unique();
            $table->jsonb('name');
            $table->string('kind', 16)->default('standard');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX tax_classes_single_default ON tax_classes (is_default) WHERE is_default');

        Schema::create('tax_rates', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('zone_id')->constrained('tax_zones')->restrictOnDelete();
            $table->foreignId('class_id')->constrained('tax_classes')->restrictOnDelete();
            $table->string('code', 64)->unique();
            $table->jsonb('name');
            $table->decimal('rate', 7, 4);
            $table->boolean('is_compound')->default(false);
            $table->smallInteger('priority')->default(0);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->string('external_code', 64)->nullable();
            $table->timestampsTz();
            $table->index(['zone_id', 'class_id', 'valid_from']);
        });
        DB::statement('ALTER TABLE tax_rates ADD CONSTRAINT tax_rates_rate_chk CHECK (rate >= 0 AND rate <= 100)');
        DB::statement('ALTER TABLE tax_rates ADD CONSTRAINT tax_rates_period_chk CHECK (valid_to IS NULL OR valid_to > valid_from)');
        DB::statement("ALTER TABLE tax_rates ADD CONSTRAINT tax_rates_no_overlap EXCLUDE USING gist (zone_id WITH =, class_id WITH =, priority WITH =, daterange(valid_from, valid_to, '[)') WITH &&)");

        Schema::create('tax_rules', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name');
            $table->string('type', 24);
            $table->jsonb('conditions')->default('{}');
            $table->jsonb('action')->default('{}');
            $table->jsonb('legal_note')->nullable();
            $table->smallInteger('priority')->default(0);
            $table->boolean('stop_processing')->default(true);
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['is_active', 'priority']);
        });

        Schema::create('tax_exemption_certificates', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('subject_type', 16);
            $table->unsignedBigInteger('subject_id');
            $table->string('number', 64);
            $table->jsonb('zone_ids')->default('[]');
            $table->jsonb('class_codes')->default('[]');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->string('status', 12)->default('pending');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['subject_type', 'subject_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['tax_exemption_certificates', 'tax_rules', 'tax_rates', 'tax_classes', 'tax_zone_members', 'tax_zones'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
