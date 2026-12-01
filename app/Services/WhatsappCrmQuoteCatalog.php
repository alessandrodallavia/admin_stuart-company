<?php

namespace App\Services;

use App\Models\CrmProduct;
use App\Models\CrmPrintType;
use Illuminate\Support\Facades\DB;

/** Admin catalog independent of public calculator slots and visibility. */
class WhatsappCrmQuoteCatalog
{
    public function build(): array
    {
        $path = rtrim(config('landing_quote.path'), '/');
        require_once $path.'/app/Support/PrintConfiguration.php';
        require_once $path.'/app/Support/CrmPositionPricing.php';
        $catalog = require $path.'/config/tshirt_calculator.php';
        $catalog['minimum_quantity'] = 1;
        $catalog['custom_quote_above_quantity'] = PHP_INT_MAX;
        $catalog['quantity_bands'] = [];
        $catalog['crm_products'] = $catalog['position_catalog'] = $catalog['models'] = $catalog['qualities'] = [];
        $types = CrmPrintType::where('is_active', true)->where('technique', '!=', 'setup')->with('priceTiers')->get()->keyBy('id');
        $setups = CrmPrintType::where('is_active', true)->where('technique', 'setup')->get()->keyBy('id');
        $rules = DB::table('crm_product_position_print_type')->get()->groupBy('crm_product_id');
        $tiers = static fn ($rows) => $rows->map(fn ($tier) => ['min' => (float) $tier->min_quantity, 'max' => $tier->max_quantity === null ? null : (float) $tier->max_quantity, 'price' => (float) $tier->unit_price])->all();
        foreach (CrmProduct::where('is_active', true)->with('priceTiers')->orderBy('code')->get() as $product) {
            $key = (string) $product->id;
            $catalog['models'][$key] = $product->name;
            $catalog['qualities'][$key] = $product->name;
            $catalog['crm_products'][$key][$key] = ['id' => $product->id, 'code' => $product->code, 'name' => $product->name, 'model_label' => $product->catalog_model ?: '', 'quality_label' => $product->catalog_range ?: ''];
            $entry = ['garment_tiers' => $tiers($product->priceTiers), 'positions' => []];
            foreach ($rules[$product->id] ?? [] as $rule) {
                $type = $types[$rule->crm_print_type_id] ?? null;
                if (! $type || ! isset(\App\Support\CrmPositionPricing::POSITIONS[$rule->position])) continue;
                $setup = $setups[$type->setup_print_type_id] ?? null;
                $entry['positions'][$rule->position][$type->id] = ['id' => $type->id, 'label' => $type->name, 'size' => $type->size_label,
                    'technique' => $type->technique, 'tiers' => $tiers($type->priceTiers),
                    'requires_setup' => $type->technique === 'embroidery' || (bool) $type->setup_print_type_id,
                    'setup' => $setup ? ['id' => $setup->id, 'name' => $setup->name, 'price' => $setup->fixed_price === null ? null : (float) $setup->fixed_price] : null];
            }
            $catalog['position_catalog'][$key][$key] = $entry;
        }

        return $catalog;
    }

    public function products(): array
    {
        $c = $this->build();
        $products = [];
        foreach ($c['models'] as $id => $name) {
            $product = $c['crm_products'][$id][$id];
            $products[] = $product + ['positions' => collect($c['position_catalog'][$id][$id]['positions'])->map(fn ($types) => collect($types)->map(fn ($type) => array_intersect_key($type, array_flip(['id', 'label', 'size']))))->all(),
                'has_prices' => count($c['position_catalog'][$id][$id]['garment_tiers']) > 0];
        }
        return ['products' => $products, 'minimum_quantity' => 1, 'maximum_quantity' => null, 'minimum_order_amount_inc_vat' => (int) round($c['minimum_order_amount_inc_vat'] * 100)];
    }
}
