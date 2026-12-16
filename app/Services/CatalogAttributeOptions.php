<?php

namespace App\Services;

use App\Models\CrmProductAttributeOption;
use Illuminate\Support\Facades\Schema;

class CatalogAttributeOptions
{
    public function choices(): array
    {
        if (!Schema::hasTable('crm_product_attribute_options')) return config('catalog_attributes');
        $options = array_fill_keys(array_keys(CrmProductAttributeOption::TYPES), []);
        foreach (CrmProductAttributeOption::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get() as $option) {
            $options[$option->kind][] = $option->name;
        }
        return $options;
    }
}
