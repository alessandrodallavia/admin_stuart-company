<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_products', fn (Blueprint $table) => $table->text('catalog_description')->nullable());

        if (!Schema::hasTable('crm_product_supplier_details')) return;

        // Keep supplier evidence intact and copy the most recently verified text.
        DB::table('crm_products')->whereNull('catalog_description')->select('id')->orderBy('id')->chunkById(200, function ($products) {
            foreach ($products as $product) {
                $description = DB::table('crm_product_supplier_details')->where('crm_product_id', $product->id)
                    ->whereNotNull('details')->whereRaw("TRIM(details) <> ''")
                    ->orderByDesc('source_checked_at')->orderBy('crm_supplier_id')->value('details');
                if ($description !== null) {
                    DB::table('crm_products')->where('id', $product->id)->whereNull('catalog_description')->update(['catalog_description' => trim($description)]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('crm_products', fn (Blueprint $table) => $table->dropColumn('catalog_description'));
    }
};
