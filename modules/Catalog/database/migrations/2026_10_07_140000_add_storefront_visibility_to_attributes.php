<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_attributes', function (Blueprint $table): void {
            // Attributes are private by default: only flagged ones are exposed by the public store API.
            $table->boolean('is_visible_on_storefront')->default(false)->after('is_comparable');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_attributes', function (Blueprint $table): void {
            $table->dropColumn('is_visible_on_storefront');
        });
    }
};
