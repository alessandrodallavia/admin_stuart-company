<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('crm_calculator_slots')->insertOrIgnore([
            'family' => 'hoodie_zip',
            'model' => 'zip',
            'quality' => 'basic',
            'crm_product_id' => DB::table('crm_products')->where('code', 'BS334')->value('id'),
            'is_enabled_on_site' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $slots = DB::table('crm_calculator_slots')->where('family', 'hoodie_zip')->pluck('id');
        DB::table('crm_calculator_slot_print_type')->whereIn('crm_calculator_slot_id', $slots)->delete();
        DB::table('crm_calculator_slots')->whereIn('id', $slots)->delete();
    }
};
