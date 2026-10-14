<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_warehouses', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 64);
            $table->jsonb('name');
            $table->jsonb('address')->default('{}');
            $table->char('country_code', 2);
            $table->string('timezone', 64)->default('UTC');
            $table->smallInteger('priority')->default(100);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        DB::statement('CREATE UNIQUE INDEX inv_warehouses_code_unique ON inv_warehouses (upper(code)) WHERE deleted_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX inv_warehouses_single_default ON inv_warehouses (is_default) WHERE is_default AND deleted_at IS NULL');

        // Channel id only: Localization owns channels (ADR-0001, no cross-module foreign key).
        Schema::create('inv_channel_warehouses', function (Blueprint $table): void {
            $table->unsignedBigInteger('channel_id');
            $table->foreignId('warehouse_id')->constrained('inv_warehouses')->cascadeOnDelete();
            $table->smallInteger('priority')->default(100);
            $table->primary(['channel_id', 'warehouse_id']);
            $table->index('warehouse_id');
        });

        Schema::create('inv_stock_items', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('warehouse_id')->constrained('inv_warehouses')->restrictOnDelete();
            $table->unsignedBigInteger('variant_id');
            $table->string('sku', 64);
            $table->decimal('on_hand', 18, 4)->default(0);
            $table->decimal('reserved', 18, 4)->default(0);
            $table->decimal('available', 18, 4)->storedAs('on_hand - reserved');
            $table->decimal('low_stock_threshold', 18, 4)->nullable();
            $table->decimal('reorder_quantity', 18, 4)->nullable();
            $table->string('backorder_policy', 8)->default('deny');
            $table->unsignedBigInteger('last_movement_id')->nullable();
            $table->timestampTz('last_movement_at')->nullable();
            $table->timestampsTz();

            $table->unique(['warehouse_id', 'variant_id']);
            $table->index('variant_id');
            $table->index('sku');
        });
        DB::statement('CREATE INDEX inv_stock_items_low_idx ON inv_stock_items (warehouse_id) WHERE low_stock_threshold IS NOT NULL AND available <= low_stock_threshold');
        DB::statement("ALTER TABLE inv_stock_items ADD CONSTRAINT inv_stock_items_policy_chk CHECK (backorder_policy IN ('deny', 'allow'))");
        DB::statement('ALTER TABLE inv_stock_items ADD CONSTRAINT inv_stock_items_reserved_chk CHECK (reserved >= 0)');
        // The invariant that stops overselling: without backorders nothing can be reserved or shipped beyond what is on hand.
        DB::statement("ALTER TABLE inv_stock_items ADD CONSTRAINT inv_stock_items_coverage_chk CHECK (backorder_policy = 'allow' OR on_hand >= reserved)");
        DB::statement('ALTER TABLE inv_stock_items ADD CONSTRAINT inv_stock_items_threshold_chk CHECK (low_stock_threshold IS NULL OR low_stock_threshold >= 0)');
        DB::statement('ALTER TABLE inv_stock_items ADD CONSTRAINT inv_stock_items_reorder_chk CHECK (reorder_quantity IS NULL OR reorder_quantity >= 0)');

        // Append-only ledger: on_hand of a stock item is the sum of its movements.
        Schema::create('inv_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('stock_item_id')->constrained('inv_stock_items')->restrictOnDelete();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('variant_id');
            $table->string('type', 16);
            $table->decimal('quantity', 18, 4);
            $table->decimal('balance_after', 18, 4);
            $table->string('reference_type', 64)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->bigInteger('unit_cost_amount')->nullable();
            $table->char('unit_cost_currency', 3)->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('idempotency_key', 191)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['stock_item_id', 'id']);
            $table->index(['reference_type', 'reference_id']);
            $table->index(['warehouse_id', 'id']);
            $table->index('variant_id');
        });
        DB::statement('CREATE INDEX inv_stock_movements_occurred_brin ON inv_stock_movements USING BRIN (occurred_at)');
        DB::statement('CREATE UNIQUE INDEX inv_stock_movements_idempotency_unique ON inv_stock_movements (idempotency_key) WHERE idempotency_key IS NOT NULL');
        DB::statement("ALTER TABLE inv_stock_movements ADD CONSTRAINT inv_stock_movements_type_chk CHECK (type IN ('receipt', 'issue', 'transfer_in', 'transfer_out', 'adjustment', 'return', 'count'))");
        DB::statement('ALTER TABLE inv_stock_movements ADD CONSTRAINT inv_stock_movements_quantity_chk CHECK (quantity <> 0)');
        DB::statement('ALTER TABLE inv_stock_movements ADD CONSTRAINT inv_stock_movements_cost_chk CHECK ((unit_cost_amount IS NULL) = (unit_cost_currency IS NULL) AND (unit_cost_amount IS NULL OR unit_cost_amount >= 0))');
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_stock_movements_immutable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'inv_stock_movements is append-only: post a reversing movement instead' USING ERRCODE = 'integrity_constraint_violation';
            END;
            $$ LANGUAGE plpgsql
            SQL);
        DB::statement('CREATE TRIGGER inv_stock_movements_no_change BEFORE UPDATE OR DELETE ON inv_stock_movements FOR EACH ROW EXECUTE FUNCTION inv_stock_movements_immutable()');

        Schema::create('inv_reservations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('stock_item_id')->constrained('inv_stock_items')->restrictOnDelete();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('variant_id');
            $table->decimal('quantity', 18, 4);
            $table->decimal('consumed_quantity', 18, 4)->default(0);
            $table->string('status', 10)->default('active');
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('source_line_id');
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->string('release_reason', 255)->nullable();
            $table->timestampsTz();

            // Idempotency of reserving one document line in one stock item.
            $table->unique(['source_type', 'source_line_id', 'stock_item_id'], 'inv_reservations_source_unique');
            $table->index(['source_type', 'source_id']);
            $table->index(['status', 'expires_at']);
            $table->index('stock_item_id');
        });
        DB::statement("ALTER TABLE inv_reservations ADD CONSTRAINT inv_reservations_status_chk CHECK (status IN ('active', 'released', 'consumed', 'expired'))");
        DB::statement('ALTER TABLE inv_reservations ADD CONSTRAINT inv_reservations_quantity_chk CHECK (quantity > 0 AND consumed_quantity >= 0 AND consumed_quantity <= quantity)');
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_reservations');
        DB::statement('DROP TRIGGER IF EXISTS inv_stock_movements_no_change ON inv_stock_movements');
        Schema::dropIfExists('inv_stock_movements');
        DB::statement('DROP FUNCTION IF EXISTS inv_stock_movements_immutable()');
        Schema::dropIfExists('inv_stock_items');
        Schema::dropIfExists('inv_channel_warehouses');
        Schema::dropIfExists('inv_warehouses');
    }
};
