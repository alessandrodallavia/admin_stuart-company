<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_product_attribute_options', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('name', 255);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['kind', 'name']);
        });
        foreach (['gender', 'fit', 'range', 'usage'] as $kind) {
            $names = config('catalog_attributes.'.$kind, []);
            if (Schema::hasColumn('crm_products', 'catalog_'.$kind)) {
                foreach (DB::table('crm_products')->whereNotNull('catalog_'.$kind)->pluck('catalog_'.$kind) as $value) {
                    $names = array_merge($names, $kind === 'usage' ? (json_decode($value, true) ?: []) : [$value]);
                }
            }
            foreach (array_values(array_unique(array_filter($names, fn ($name) => is_string($name) && trim($name) !== ''))) as $index => $name) {
                DB::table('crm_product_attribute_options')->insertOrIgnore(['kind' => $kind, 'name' => $name, 'sort_order' => $index, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_product_attribute_options');
    }
};
