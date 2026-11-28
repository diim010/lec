<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ten_tenants', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 150);
            // DNS-safe single label, stored lowercase. Uniqueness is on lower(subdomain).
            $table->string('subdomain', 63);
            // Optional custom domain (hostname, no scheme/path), stored lowercase.
            $table->string('domain', 253)->nullable();
            $table->string('contact_email', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        DB::statement('CREATE UNIQUE INDEX ten_tenants_subdomain_unique ON ten_tenants (lower(subdomain)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX ten_tenants_domain_unique ON ten_tenants (lower(domain)) WHERE domain IS NOT NULL AND deleted_at IS NULL');
        DB::statement("ALTER TABLE ten_tenants ADD CONSTRAINT ten_tenants_subdomain_chk CHECK (subdomain ~ '^[a-z0-9]([a-z0-9-]*[a-z0-9])?$')");

        Schema::create('ten_distributors', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 150);
            $table->string('code', 64);
            // Optional owning tenant (same module); null = platform-level distributor.
            $table->foreignId('tenant_id')->nullable()->constrained('ten_tenants')->nullOnDelete();
            $table->string('contact_email', 255)->nullable();
            $table->string('contact_phone', 32)->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index('tenant_id');
        });
        DB::statement('CREATE UNIQUE INDEX ten_distributors_code_unique ON ten_distributors (lower(code)) WHERE deleted_at IS NULL');
        DB::statement("ALTER TABLE ten_distributors ADD CONSTRAINT ten_distributors_code_chk CHECK (code ~ '^[A-Za-z0-9][A-Za-z0-9_-]*$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('ten_distributors');
        Schema::dropIfExists('ten_tenants');
    }
};
