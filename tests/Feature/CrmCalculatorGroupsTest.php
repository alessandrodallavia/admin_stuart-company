<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\CrmCalculatorGroup;
use App\Models\CrmCalculatorSlot;
use App\Models\CrmProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CrmCalculatorGroupsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): AdminUser
    {
        return AdminUser::create(['name' => 'Owner', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'role' => 'owner', 'is_active' => true]);
    }

    public function test_migration_preserves_existing_slots_and_seeds_groups_and_bindings(): void
    {
        $this->assertSame(13, CrmCalculatorSlot::count());
        $this->assertSame(2, CrmCalculatorGroup::count());
        $this->assertSame(5, DB::table('crm_calculator_landing_groups')->count());
        $group = CrmCalculatorGroup::where('key', 'hoodie')->sole();
        $default = CrmCalculatorSlot::findOrFail($group->default_slot_id);
        $this->assertSame('hood', $default->model);
        $this->assertSame('basic', $default->quality);
        $this->actingAs($this->owner(), 'admin')->get(route('admin.crm-catalog.calculator.index'))
            ->assertOk()->assertSee('Nuovo gruppo felpe')->assertSee('Aggiungi modello / qualità')->assertSee('Impostazioni gruppo');
    }

    public function test_owner_can_create_models_qualities_and_bind_a_landing_without_changing_prices(): void
    {
        $this->actingAs($this->owner(), 'admin');
        $this->post(route('admin.crm-catalog.calculator.groups.store'), ['name' => 'Sanitari'])->assertSessionHasNoErrors();
        $group = CrmCalculatorGroup::where('name', 'Sanitari')->sole();
        $product = CrmProduct::create(['code' => 'BS330', 'name' => 'Half Zip', 'unit_cost' => 5, 'is_active' => true, 'is_visible_on_site' => false]);
        $input = ['model_label' => 'Half Zip', 'quality_label' => 'Basic', 'crm_product_id' => $product->id, 'sort_order' => 10];
        $this->post(route('admin.crm-catalog.calculator.slots.store', $group), $input)->assertSessionHasNoErrors();
        $slot = CrmCalculatorSlot::where('family', $group->key)->sole();
        $this->assertSame('half-zip', $slot->model);
        $this->assertFalse($slot->is_enabled_on_site);
        $this->post(route('admin.crm-catalog.calculator.slots.store', $group), [...$input, 'quality_label' => 'Economic'])->assertSessionHasNoErrors();
        $this->assertSame(2, CrmCalculatorSlot::where('family', $group->key)->count());
        $this->post(route('admin.crm-catalog.calculator.slots.store', $group), $input)->assertSessionHasErrors('quality_label');
        $this->patch(route('admin.crm-catalog.calculator.groups.update', $group), ['name' => 'Sanitari', 'default_slot_id' => $slot->id, 'landing_keys' => ['medici-sanitari']])->assertSessionHasNoErrors();
        $this->assertSame($group->id, DB::table('crm_calculator_landing_groups')->where('landing_key', 'medici-sanitari')->value('crm_calculator_group_id'));
        $this->assertEquals($slot->id, $group->fresh()->default_slot_id);
        $this->assertSame(5, DB::table('crm_calculator_landing_groups')->count());
        $this->assertFalse($product->fresh()->is_visible_on_site);
        $this->assertDatabaseCount('crm_product_price_tiers', 0);
        $foreign = CrmCalculatorSlot::where('family', 'hoodie')->firstOrFail();
        $this->patch(route('admin.crm-catalog.calculator.groups.update', $group), ['name' => 'Sanitari', 'default_slot_id' => $foreign->id])->assertSessionHasErrors('default_slot_id');
    }

    public function test_labels_and_order_change_without_changing_keys_or_other_groups(): void
    {
        $slot = CrmCalculatorSlot::where('family', 'hoodie')->where('model', 'hood')->where('quality', 'basic')->sole();
        $this->actingAs($this->owner(), 'admin')->patch(route('admin.crm-catalog.calculator.update', $slot), [
            'crm_product_id' => null, 'is_enabled_on_site' => 0, 'model_label' => 'Con cappuccio', 'quality_label' => 'Standard', 'sort_order' => 42,
        ])->assertSessionHasNoErrors();
        $this->assertSame('hood', $slot->fresh()->model);
        $this->assertSame('basic', $slot->fresh()->quality);
        $this->assertSame(42, $slot->fresh()->sort_order);
        $this->assertSame(3, CrmCalculatorSlot::where('family', 'hoodie')->where('model_label', 'Con cappuccio')->count());
        $this->assertSame('Basic', CrmCalculatorSlot::where('family', 'hoodie_zip')->sole()->quality_label);
    }

    public function test_new_display_names_do_not_collide_with_legacy_internal_keys(): void
    {
        $group = CrmCalculatorGroup::where('key', 'hoodie_zip')->sole();
        $harlem = CrmCalculatorSlot::where('family', 'hoodie_zip')->sole();
        $product = CrmProduct::create(['code' => 'BS333', 'name' => 'Vega', 'is_active' => true]);
        $input = ['model_label' => 'Zip', 'quality_label' => 'Basic', 'crm_product_id' => $product->id, 'sort_order' => 21];
        $this->actingAs($this->owner(), 'admin')->post(route('admin.crm-catalog.calculator.slots.store', $group), $input)->assertSessionHasNoErrors();
        $vega = CrmCalculatorSlot::where('family', $group->key)->where('crm_product_id', $product->id)->sole();
        $this->assertSame('Zip · Basic', $vega->label);
        $this->assertNotSame($harlem->model, $vega->model);
        $this->assertSame('basic', $vega->quality);
        $this->assertSame('Zip senza cappuccio · Basic', $harlem->fresh()->label);
        $this->post(route('admin.crm-catalog.calculator.slots.store', $group), $input)->assertSessionHasErrors('quality_label');
        $vega->update(['quality_label' => 'Standard']);
        $harlem->update(['quality_label' => 'Standard']);
        $this->post(route('admin.crm-catalog.calculator.slots.store', $group), $input)->assertSessionHasNoErrors();
        $newQuality = CrmCalculatorSlot::where('family', $group->key)->where('model', $vega->model)->where('quality_label', 'Basic')->sole();
        $this->assertNotSame('basic', $newQuality->quality);
    }

    public function test_delete_guards_and_permissions(): void
    {
        $this->actingAs($this->owner(), 'admin');
        $group = CrmCalculatorGroup::where('key', 'hoodie_zip')->sole();
        $this->delete(route('admin.crm-catalog.calculator.groups.destroy', $group))->assertSessionHasErrors('group');
        $slot = CrmCalculatorSlot::where('family', $group->key)->sole();
        $slot->update(['is_enabled_on_site' => true]);
        $this->delete(route('admin.crm-catalog.calculator.slots.destroy', $slot))->assertSessionHasErrors('slot');
        $slot->update(['is_enabled_on_site' => false]);
        $this->delete(route('admin.crm-catalog.calculator.slots.destroy', $slot))->assertSessionHasNoErrors();
        $this->assertNull($group->fresh()->default_slot_id);
        $operator = $this->owner(); $operator->update(['role' => 'operator']);
        $this->actingAs($operator, 'admin')->post(route('admin.crm-catalog.calculator.groups.store'), ['name' => 'Forbidden'])->assertForbidden();
    }
}
