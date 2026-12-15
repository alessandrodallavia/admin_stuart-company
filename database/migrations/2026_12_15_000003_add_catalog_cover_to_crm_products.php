<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_products', fn (Blueprint $table) => $table->string('catalog_cover_path', 1024)->nullable());
    }

    public function down(): void
    {
        Schema::table('crm_products', fn (Blueprint $table) => $table->dropColumn('catalog_cover_path'));
    }
};
