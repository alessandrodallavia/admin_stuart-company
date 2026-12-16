<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\CrmProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmProductAttributesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(AdminUser::create(['name' => 'Catalogo', 'email' => 'attributi@example.test', 'password' => 'password', 'role' => 'owner', 'is_active' => true]), 'admin');
    }

    public function test_admin_can_populate_filter_attributes_and_legacy_edits_preserve_them(): void
    {
        \App\Models\CrmProductCategory::create(['name' => 'Cappuccio', 'slug' => 'cappuccio', 'is_active' => true]);
        $data = ['code' => 'F01', 'name' => 'Felpa', 'unit_cost' => 5];
        $this->post(route('admin.crm-catalog.products.store'), $data + [
            'catalog_fit' => ' Regular ', 'catalog_model' => 'Cappuccio', 'catalog_gender' => 'Uomo/Unisex', 'catalog_range' => 'Basic',
            'catalog_weight_gsm' => 280, 'catalog_composition' => 'Cotone', 'catalog_dye' => 'Classica',
            'catalog_usage_text' => "Azienda, Sport\nEventi, Sport",
        ])->assertSessionHasNoErrors();
        $product = CrmProduct::sole();
        $this->assertSame('Regular', $product->catalog_fit);
        $this->assertSame(['Azienda', 'Sport', 'Eventi'], $product->catalog_usage);
        $this->assertSame(280, $product->catalog_weight_gsm);
        $tier = $product->priceTiers()->create(['min_quantity' => 10, 'unit_cost' => 5, 'unit_price' => 12]);
        $this->patch(route('admin.crm-catalog.products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame('Regular', $product->fresh()->catalog_fit);
        $this->assertSame('12.0000', $tier->fresh()->unit_price);
        $this->get(route('admin.crm-catalog.index'))->assertOk()->assertSee('Vestibilità')->assertSee('catalog_fit', false)->assertSee('Azienda')->assertSee('Sport')->assertSee('Eventi');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_fit' => '', 'catalog_usage_text' => ''])->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->catalog_fit);
        $this->assertSame([], $product->fresh()->catalog_usage);
    }

    public function test_size_chart_can_be_saved_preserved_and_removed(): void
    {
        $data = ['code' => 'CH01', 'name' => 'Felpa misure', 'unit_cost' => 5];
        $chart = [['size' => 'M', 'width' => 54, 'length' => 70, 'sleeve' => null]];
        $this->post(route('admin.crm-catalog.products.store'), $data + ['sizes' => ['M', 'L'], 'catalog_size_chart' => $chart])->assertSessionHasNoErrors();
        $product = CrmProduct::sole();
        $this->assertSame($chart, $product->catalog_size_chart);
        $this->patch(route('admin.crm-catalog.products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame($chart, $product->fresh()->catalog_size_chart);
        $this->get(route('admin.crm-catalog.index'))->assertOk()->assertSee('Tabella taglie')->assertSee('Misure del prodotto');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_size_chart' => [['size' => 'M', 'width' => -1]]])->assertSessionHasErrors('catalog_size_chart.0.width');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_size_chart' => [['size' => 'M']]])->assertSessionHasErrors('catalog_size_chart.0.size');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_size_chart' => [['size' => 'XXL', 'width' => 60]]])->assertSessionHasErrors('catalog_size_chart.0.size');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['sizes' => ['L']])->assertSessionHasErrors('catalog_size_chart.0.size');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['size_chart_present' => 1])->assertSessionHasNoErrors();
        $this->assertSame([], $product->fresh()->catalog_size_chart);
    }

    public function test_custom_measurement_columns_and_ranges_are_saved_and_validated(): void
    {
        $data = ['code' => 'CUSTOM', 'name' => 'Prodotto misure', 'unit_cost' => 5, 'sizes' => ['M', 'L'], 'size_chart_present' => 1];
        $columns = ['Mezzo petto', 'Lunghezza capo', 'Altezza persona'];
        $rows = [['size' => 'M', 'values' => ['52,5', '70', '170-180']]];
        $this->post(route('admin.crm-catalog.products.store'), $data + ['size_chart_columns' => $columns, 'catalog_size_chart' => $rows])->assertSessionHasNoErrors();
        $product = CrmProduct::sole();
        $this->assertSame(['columns' => $columns, 'rows' => $rows], $product->catalog_size_chart);
        $this->get(route('admin.crm-catalog.index'))->assertOk()->assertSee('Mezzo petto')->assertSee('Altezza persona');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['size_chart_columns' => ['Petto', 'petto'], 'catalog_size_chart' => $rows])->assertSessionHasErrors();
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['size_chart_columns' => ['Petto'], 'catalog_size_chart' => $rows])->assertSessionHasErrors('catalog_size_chart.0.values');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['size_chart_columns' => $columns, 'catalog_size_chart' => [['size' => 'M', 'values' => ['abc']]]])->assertSessionHasErrors('catalog_size_chart.0.values.0');
    }

    public function test_description_is_editable_preserved_by_legacy_requests_and_can_be_cleared(): void
    {
        $data = ['code' => 'DESC', 'name' => 'Felpa descrizione', 'unit_cost' => 5];
        $this->post(route('admin.crm-catalog.products.store'), $data + ['catalog_description' => '  Descrizione del prodotto  '])->assertSessionHasNoErrors();
        $product = CrmProduct::sole();
        $this->assertSame('Descrizione del prodotto', $product->catalog_description);
        $this->patch(route('admin.crm-catalog.products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame('Descrizione del prodotto', $product->fresh()->catalog_description);
        $this->get(route('admin.crm-catalog.index'))->assertOk()->assertSee('Descrizione del prodotto');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_description' => str_repeat('a', 10001)])->assertSessionHasErrors('catalog_description');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_description' => ''])->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->catalog_description);
    }

    public function test_cover_is_selected_only_from_the_products_own_photos(): void
    {
        $product = CrmProduct::create(['code' => 'COVER', 'name' => 'Felpa cover', 'unit_cost' => 5]);
        $color = $product->colors()->create(['code' => 'BK', 'name' => 'Black']);
        \Illuminate\Support\Facades\DB::table('crm_product_colors')->where('id', $color->id)->update(['mockup_front_path' => 'felpa-front.webp', 'mockup_back_path' => 'felpa-back.webp']);
        $data = ['code' => 'COVER', 'name' => 'Felpa cover', 'unit_cost' => 5];
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_cover_path' => 'felpa-back.webp'])->assertSessionHasNoErrors();
        $this->assertSame('felpa-back.webp', $product->fresh()->catalog_cover_path);
        $this->patch(route('admin.crm-catalog.products.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame('felpa-back.webp', $product->fresh()->catalog_cover_path);
        $this->get(route('admin.crm-catalog.index'))->assertOk()->assertSee('Copertina scheda PDF')->assertSee('Black · Retro');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_cover_path' => '../private.png'])->assertSessionHasErrors('catalog_cover_path');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_cover_path' => ''])->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->catalog_cover_path);
    }

    public function test_catalog_dropdowns_accept_only_choices_and_preserve_legacy_values(): void
    {
        $category = \App\Models\CrmProductCategory::create(['name' => 'Girocollo', 'slug' => 'girocollo', 'is_active' => true]);
        $data = ['code' => 'SELECT', 'name' => 'Felpa', 'unit_cost' => 5];
        $attributes = ['catalog_model' => 'Girocollo', 'catalog_gender' => 'Uomo/Unisex', 'catalog_fit' => 'Boxy', 'catalog_range' => 'Economic', 'catalog_usage_present' => 1, 'catalog_usage' => ['Aziende e staff', 'Merchandising e brand']];
        $this->post(route('admin.crm-catalog.products.store'), $data + $attributes)->assertSessionHasNoErrors();
        $product = CrmProduct::sole();
        $this->assertSame($attributes['catalog_usage'], $product->catalog_usage);
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_fit' => 'Inventata'])->assertSessionHasErrors('catalog_fit');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_model' => 'Non categoria'])->assertSessionHasErrors('catalog_model');
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_usage_present' => 1])->assertSessionHasNoErrors();
        $this->assertSame([], $product->fresh()->catalog_usage);
        $product->update(['catalog_gender' => 'Unisex', 'catalog_range' => 'Economico']);
        $this->patch(route('admin.crm-catalog.products.update', $product), $data + ['catalog_gender' => 'Unisex', 'catalog_range' => 'Economico'])->assertSessionHasNoErrors();
        $this->assertSame('Economico', $product->fresh()->catalog_range);
        $this->get(route('admin.crm-catalog.index'))->assertOk()->assertSee('select name="catalog_gender"', false)->assertSee('select name="catalog_model"', false)->assertSee('Economico (valore attuale)');
    }

    public function test_invalid_filter_attributes_do_not_create_partial_products(): void
    {
        $data = ['code' => 'F01', 'name' => 'Felpa', 'unit_cost' => 5];
        $this->post(route('admin.crm-catalog.products.store'), $data + ['catalog_weight_gsm' => -1])->assertSessionHasErrors('catalog_weight_gsm');
        $this->post(route('admin.crm-catalog.products.store'), $data + ['catalog_usage_text' => implode(',', range(1, 21))])->assertSessionHasErrors('catalog_usage_text');
        $this->post(route('admin.crm-catalog.products.store'), $data + ['catalog_fit' => ['Regular']])->assertSessionHasErrors('catalog_fit');
        $this->assertDatabaseCount('crm_products', 0);
    }
}
