<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_calculator_groups', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('name', 100);
            $table->unsignedBigInteger('default_slot_id')->nullable();
            $table->timestamps();
        });
        Schema::create('crm_calculator_landing_groups', function (Blueprint $table) {
            $table->string('landing_key', 40)->primary();
            $table->foreignId('crm_calculator_group_id')->constrained('crm_calculator_groups')->restrictOnDelete();
        });
        Schema::table('crm_calculator_slots', function (Blueprint $table) {
            $table->string('model_label', 100)->nullable();
            $table->string('quality_label', 100)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
        });
        foreach (['hoodie' => 'Felpe', 'hoodie_zip' => 'Felpe - Zip senza cappuccio'] as $key => $name) {
            $default = DB::table('crm_calculator_slots')->where('family', $key)->where('model', $key === 'hoodie' ? 'hood' : 'zip')->where('quality', 'basic')->value('id');
            $group = DB::table('crm_calculator_groups')->insertGetId(['key' => $key, 'name' => $name, 'default_slot_id' => $default, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($key === 'hoodie' ? ['core', 'intento-forte', 'ricamo', 'medici-sanitari'] : ['zip-senza-cappuccio'] as $landing) {
                DB::table('crm_calculator_landing_groups')->insert(['landing_key' => $landing, 'crm_calculator_group_id' => $group]);
            }
            foreach (DB::table('crm_calculator_slots')->where('family', $key)->get() as $slot) {
                $labels = $key === 'hoodie_zip' ? ['zip' => 'Zip senza cappuccio'] : ['hood' => 'Cappuccio', 'crewneck' => 'Girocollo', 'zip' => 'Zip'];
                $modelOrder = array_search($slot->model, array_keys($labels), true);
                $qualityOrder = array_search($slot->quality, ['economic', 'basic', 'organic'], true);
                DB::table('crm_calculator_slots')->where('id', $slot->id)->update([
                    'model_label' => $labels[$slot->model] ?? ucfirst($slot->model),
                    'quality_label' => ucfirst($slot->quality),
                    'sort_order' => ($modelOrder === false ? 9 : $modelOrder) * 10 + ($qualityOrder === false ? 9 : $qualityOrder),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_calculator_landing_groups');
        Schema::dropIfExists('crm_calculator_groups');
        Schema::table('crm_calculator_slots', fn (Blueprint $table) => $table->dropColumn(['model_label', 'quality_label', 'sort_order']));
    }
};
