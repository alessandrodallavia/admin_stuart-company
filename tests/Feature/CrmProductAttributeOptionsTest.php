<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\CrmProduct;
use App\Models\CrmProductAttributeOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmProductAttributeOptionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(AdminUser::create(['name' => 'Catalogo', 'email' => 'options@example.test', 'password' => 'password', 'role' => 'owner', 'is_active' => true]), 'admin');
    }

    public function test_create_rename_deactivate_and_delete_options_without_losing_product_data(): void
    {
        $url = route('admin.crm-catalog.attributes.store');
        $this->post($url, ['kind' => 'fit', 'name' => 'Relaxed', 'sort_order' => 3])->assertSessionHasNoErrors();
        $option = CrmProductAttributeOption::where('kind', 'fit')->where('name', 'Relaxed')->sole();
        $this->get(route('admin.crm-catalog.index'))->assertOk()->assertSee('Relaxed');
        $this->post(route('admin.crm-catalog.products.store'), ['code' => 'FIT', 'name' => 'Felpa', 'unit_cost' => 5, 'catalog_fit' => 'Relaxed'])->assertSessionHasNoErrors();
        $product = CrmProduct::sole();
        $this->patch(route('admin.crm-catalog.attributes.update', $option), ['name' => 'Relaxed fit', 'sort_order' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Relaxed fit', $product->fresh()->catalog_fit);
        $this->delete(route('admin.crm-catalog.attributes.destroy', $option))->assertSessionHasErrors('attribute');
        $this->patch(route('admin.crm-catalog.attributes.update', $option), ['name' => 'Relaxed fit', 'sort_order' => 1, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertNotContains('Relaxed fit', app(\App\Services\CatalogAttributeOptions::class)->choices()['fit']);
        $this->patch(route('admin.crm-catalog.products.update', $product), ['code' => 'FIT', 'name' => 'Felpa', 'unit_cost' => 5, 'catalog_fit' => 'Relaxed fit'])->assertSessionHasNoErrors();
        $this->post(route('admin.crm-catalog.products.store'), ['code' => 'FIT2', 'name' => 'Felpa nuova', 'unit_cost' => 5, 'catalog_fit' => 'Relaxed fit'])->assertSessionHasErrors('catalog_fit');
        $product->update(['catalog_fit' => null]);
        $this->delete(route('admin.crm-catalog.attributes.destroy', $option))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('crm_product_attribute_options', ['id' => $option->id]);
    }

    public function test_usage_rename_updates_only_the_matching_usage_and_preserves_other_values(): void
    {
        $option = CrmProductAttributeOption::where('kind', 'usage')->where('name', 'Aziende e staff')->sole();
        $product = CrmProduct::create(['code' => 'USAGE', 'name' => 'Felpa', 'unit_cost' => 5, 'catalog_usage' => ['Aziende e staff', 'Tempo libero']]);
        $this->patch(route('admin.crm-catalog.attributes.update', $option), ['name' => 'Staff aziendale', 'sort_order' => 2, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Staff aziendale', 'Tempo libero'], $product->fresh()->catalog_usage);
        $this->get(route('admin.crm-catalog.attributes.index'))->assertOk()->assertSee('Staff aziendale')->assertSee('1 prodotto associato');
        $this->post(route('admin.crm-catalog.attributes.store'), ['kind' => 'usage', 'name' => 'Staff aziendale'])->assertSessionHasErrors('name');
    }

    public function test_option_management_requires_catalog_permissions(): void
    {
        $user = AdminUser::create(['name' => 'Lettore', 'email' => 'reader@example.test', 'password' => 'password', 'role' => 'custom', 'permissions' => ['crm_catalog.view'], 'is_active' => true]);
        $this->actingAs($user, 'admin')->get(route('admin.crm-catalog.attributes.index'))->assertOk();
        $this->post(route('admin.crm-catalog.attributes.store'), ['kind' => 'fit', 'name' => 'Speciale'])->assertForbidden();
    }
}
