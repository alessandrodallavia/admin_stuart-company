<?php

namespace App\Services;

use App\Models\CrmBrand;
use App\Models\CrmProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class CrmProductCatalogService
{
    public function save(Request $request, ?CrmProduct $product = null): CrmProduct
    {
        $managedChoices = app(CatalogAttributeOptions::class)->choices();
        $attributeOptions = [];
        foreach (['model', 'gender', 'fit', 'range'] as $attribute) {
            $values = $attribute === 'model' ? \App\Models\CrmProductCategory::pluck('name')->all() : $managedChoices[$attribute];
            $attributeOptions[$attribute] = array_values(array_unique([...$values, ...array_filter([$product?->{'catalog_'.$attribute}])]));
            if (is_string($request->input('catalog_'.$attribute))) $request->merge(['catalog_'.$attribute => trim($request->input('catalog_'.$attribute))]);
        }
        $data = $request->validate([
            'code' => ['required', 'string', 'max:100', Rule::unique('crm_products', 'code')->ignore($product)],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'regex:/^(?=.*[a-z])[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('crm_products', 'slug')->ignore($product)],
            'unit_cost' => ['required', 'numeric', 'min:0'],
            'catalog_cover_path' => ['nullable', 'string', 'max:1024'],
            'catalog_description' => ['nullable', 'string', 'max:10000'],
            'catalog_model' => ['nullable', 'string', Rule::in($attributeOptions['model'])],
            'catalog_gender' => ['nullable', 'string', Rule::in($attributeOptions['gender'])],
            'catalog_fit' => ['nullable', 'string', Rule::in($attributeOptions['fit'])],
            'catalog_range' => ['nullable', 'string', Rule::in($attributeOptions['range'])],
            'catalog_composition' => ['nullable', 'string', 'max:255'],
            'catalog_dye' => ['nullable', 'string', 'max:255'],
            'catalog_weight_gsm' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'size_chart_present' => ['sometimes', 'boolean'],
            'catalog_size_chart' => ['sometimes', 'array', 'max:100'],
            'catalog_size_chart.*' => ['array:size,width,length,sleeve,values'],
            'size_chart_columns' => ['sometimes', 'array', 'max:8'],
            'size_chart_columns.*' => ['required', 'string', 'max:60', 'distinct:ignore_case'],
            'catalog_size_chart.*.values' => ['sometimes', 'array', 'max:8'],
            'catalog_size_chart.*.values.*' => ['nullable', 'string', 'max:30', 'regex:/^\d+(?:[.,]\d+)?(?:\s*-\s*\d+(?:[.,]\d+)?)?$/'],
            'catalog_size_chart.*.size' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'catalog_size_chart.*.width' => ['nullable', 'numeric', 'gt:0', 'max:300'],
            'catalog_size_chart.*.length' => ['nullable', 'numeric', 'gt:0', 'max:300'],
            'catalog_size_chart.*.sleeve' => ['nullable', 'numeric', 'gt:0', 'max:300'],
            'catalog_usage_present' => ['sometimes', 'boolean'],
            'catalog_usage' => ['sometimes', 'array', 'max:20'],
            'catalog_usage.*' => ['string', 'distinct', Rule::in([...$managedChoices['usage'], ...($product?->catalog_usage ?? [])])],
            'catalog_usage_text' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'crm_product_category_id' => ['nullable', 'integer', 'exists:crm_product_categories,id'],
            'crm_brand_id' => ['nullable', 'integer', 'exists:crm_brands,id'],
            'supplier_ids' => ['sometimes', 'array', 'max:100'],
            'supplier_ids.*' => ['required', 'integer', 'distinct', 'exists:crm_suppliers,id'],
            'is_visible_on_site' => ['sometimes', 'boolean'],
            'supplier_product_url' => ['nullable', 'url:http,https', 'max:2048'],
            'colors_text' => ['sometimes', 'nullable', 'string', 'max:30000'],
            'sizes_text' => ['sometimes', 'nullable', 'string', 'max:6000'],
            'colors' => ['sometimes', 'array', 'max:200'],
            'colors.*' => ['array:code,name,hex,sizes_restricted,sizes'],
            'colors.*.code' => ['nullable', 'string', 'max:100'],
            'colors.*.name' => ['required', 'string', 'max:100'],
            'colors.*.sizes_restricted' => ['sometimes', 'boolean'],
            'colors.*.sizes' => ['sometimes', 'array', 'max:100'],
            'colors.*.sizes.*' => ['required', 'string', 'max:50'],
            'colors.*.hex' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sizes' => ['sometimes', 'array', 'max:100'],
            'sizes.*' => ['required', 'string', 'max:50'],
            'variants_present' => ['sometimes', 'boolean'],
            'datasheet' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'remove_datasheet' => ['sometimes', 'boolean'],
        ]);
        foreach (['description', 'model', 'gender', 'fit', 'range', 'composition', 'dye'] as $attribute) {
            $key = 'catalog_'.$attribute;
            if (array_key_exists($key, $data)) {
                $data[$key] = filled(trim($data[$key] ?? '')) ? trim($data[$key]) : null;
            }
        }
        if (array_key_exists('catalog_usage_text', $data)) {
            $usage = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\r\n]+/', $data['catalog_usage_text'] ?? '')))));
            if (count($usage) > 20 || collect($usage)->contains(fn ($value) => mb_strlen($value) > 100)) {
                throw ValidationException::withMessages(['catalog_usage_text' => 'Inserisci fino a 20 utilizzi, ciascuno entro 100 caratteri.']);
            }
            $data['catalog_usage'] = $usage;
        }
        if ($request->boolean('size_chart_present') || array_key_exists('catalog_size_chart', $data)) {
            $data['catalog_size_chart'] = array_values($data['catalog_size_chart'] ?? []);
            foreach ($data['catalog_size_chart'] as $index => &$row) {
                $row['size'] = trim($row['size']);
                if ($row['size'] === '' || !collect(isset($row['values']) ? $row['values'] : collect($row)->except('size')->all())->contains(fn ($value) => $value !== null && $value !== '')) {
                    throw ValidationException::withMessages(['catalog_size_chart.'.$index.'.size' => 'Indica la taglia e almeno una misura in centimetri.']);
                }
            }
            unset($row);
            if (array_key_exists('size_chart_columns', $data) || $request->boolean('size_chart_present')) {
                $columns = array_map('trim', $data['size_chart_columns'] ?? []);
                if (count(array_unique(array_map('mb_strtolower', $columns))) !== count($columns) || in_array('', $columns, true)) {
                    throw ValidationException::withMessages(['size_chart_columns' => 'Ogni misura deve avere un nome diverso e non vuoto.']);
                }
                foreach ($data['catalog_size_chart'] as $index => $row) {
                    if (count($row['values'] ?? []) > count($columns) || !$columns) {
                        throw ValidationException::withMessages(['catalog_size_chart.'.$index.'.values' => 'Definisci le misure del prodotto prima di compilare i valori.']);
                    }
                }
                $data['catalog_size_chart'] = $columns ? ['columns' => array_values($columns), 'rows' => $data['catalog_size_chart']] : [];
            }
        }
        if ($request->boolean('catalog_usage_present')) $data['catalog_usage'] = array_values($data['catalog_usage'] ?? []);
        if (empty($data['slug'])) {
            unset($data['slug']);
        }
        $product ??= new CrmProduct(['is_active' => true]);
        $suppliers = array_key_exists('supplier_ids', $data) ? $data['supplier_ids'] : null;
        // An HTML form sends no values for an empty checkbox group.
        if ($request->boolean('metadata_present')) {
            $suppliers ??= [];
            $data['is_visible_on_site'] = $request->boolean('is_visible_on_site');
        }
        $brandId = array_key_exists('crm_brand_id', $data) ? $data['crm_brand_id'] : $product->crm_brand_id;
        $selectedSuppliers = $suppliers ?? ($product->exists ? $product->suppliers()->pluck('crm_suppliers.id')->all() : []);
        // Keep the legacy text format compatible with existing integrations;
        // the catalog UI now sends structured colors and individual sizes.
        $colors = array_key_exists('colors', $data) || $request->boolean('variants_present')
            ? $this->structuredColors($data['colors'] ?? [])
            : (array_key_exists('colors_text', $data) ? $this->colors($data['colors_text'] ?? '') : null);
        $sizes = array_key_exists('sizes', $data) || $request->boolean('variants_present')
            ? $this->structuredSizes($data['sizes'] ?? [])
            : (array_key_exists('sizes_text', $data) ? $this->sizes($data['sizes_text'] ?? '') : null);
        $chart = $data['catalog_size_chart'] ?? $product->catalog_size_chart ?? [];
        $availableSizeNames = $sizes !== null ? array_column($sizes, 'name') : ($product->exists ? $product->sizes()->pluck('name')->all() : []);
        foreach (($chart['rows'] ?? $chart) as $index => $row) {
            if (!in_array($row['size'], $availableSizeNames, true)) {
                throw ValidationException::withMessages(['catalog_size_chart.'.$index.'.size' => 'Seleziona una delle taglie disponibili del prodotto oppure rimuovi la relativa riga di misure.']);
            }
        }
        if (array_key_exists('catalog_cover_path', $data)) {
            $data['catalog_cover_path'] = filled($data['catalog_cover_path']) ? $data['catalog_cover_path'] : null;
            $paths = $product->exists ? $product->colors()->get()->flatMap(fn ($color) => array_map(fn ($side) => $color->{'mockup_'.$side.'_path'}, ['front', 'back']))->filter()->all() : [];
            if ($data['catalog_cover_path'] !== null && !in_array($data['catalog_cover_path'], $paths, true)) {
                throw ValidationException::withMessages(['catalog_cover_path' => 'Scegli una foto fronte o retro già associata a questo prodotto.']);
            }
        }
        $oldFile = $product->datasheet_path;
        $newFile = null;

        try {
            DB::transaction(function () use ($request, &$product, &$newFile, $data, $brandId, $selectedSuppliers, $suppliers, $colors, $sizes) {
                $brand = $brandId ? CrmBrand::lockForUpdate()->findOrFail($brandId) : null;
                $allowed = $brand?->suppliers()->pluck('crm_suppliers.id')->all() ?? [];
                if (array_diff($selectedSuppliers, $allowed)) {
                    throw ValidationException::withMessages(['supplier_ids' => 'Seleziona un brand e fornitori associati a quel brand.']);
                }
                $product->fill(collect($data)->only(['code', 'name', 'slug', 'unit_cost', 'crm_brand_id', 'crm_product_category_id', 'is_visible_on_site', 'supplier_product_url', 'catalog_model', 'catalog_gender', 'catalog_fit', 'catalog_range', 'catalog_composition', 'catalog_dye', 'catalog_weight_gsm', 'catalog_usage', 'catalog_size_chart', 'catalog_description', 'catalog_cover_path'])->all());
                if ($request->boolean('remove_datasheet')) {
                    $product->datasheet_path = null;
                    $product->datasheet_filename = null;
                }
                if ($request->hasFile('datasheet')) {
                    $newFile = $request->file('datasheet')->store('crm-catalog/datasheets', 'local');
                    if (! $newFile) {
                        throw new RuntimeException('Impossibile salvare la scheda tecnica.');
                    }
                    $product->datasheet_path = $newFile;
                    $product->datasheet_filename = mb_substr($request->file('datasheet')->getClientOriginalName(), 0, 255);
                }
                $product->save();
                if ($suppliers !== null) {
                    $product->suppliers()->sync($suppliers);
                }
                if ($colors !== null) {
                    $ids = [];
                    foreach ($colors as $color) {
                        $attributes = collect($color)->except(['sizes', 'matrix_present', 'input_index'])->all();
                        $ids[] = $product->colors()->updateOrCreate(['code' => $color['code']], $attributes)->id;
                    }
                    $product->colors()->whereNotIn('id', $ids)->delete();
                }
                if ($sizes !== null) {
                    $ids = [];
                    foreach ($sizes as $size) {
                        $ids[] = $product->sizes()->updateOrCreate(['name' => $size['name']], $size)->id;
                    }
                    $product->sizes()->whereNotIn('id', $ids)->delete();
                }
                if ($colors !== null || $sizes !== null) {
                    $availableSizes = $product->sizes()->get();
                    $submitted = collect($colors ?? [])->keyBy(fn ($color) => mb_strtolower($color['code']));
                    foreach ($product->colors()->with('sizes')->get() as $color) {
                        $input = $submitted->get(mb_strtolower($color->code));
                        if ($input && ($input['matrix_present'] ?? false)) {
                            $names = array_map('trim', $input['sizes']);
                            $known = $availableSizes->keyBy(fn ($size) => mb_strtolower($size->name));
                            foreach ($names as $name) {
                                if (! $known->has(mb_strtolower($name))) {
                                    throw ValidationException::withMessages(['colors.'.$input['input_index'].'.sizes' => 'La taglia '.$name.' non è tra le taglie del prodotto.']);
                                }
                            }
                            $chosen = collect($names)->map(fn ($name) => $known->get(mb_strtolower($name))->id)->all();
                        } else {
                            // Metadata-only or legacy requests must preserve imported restrictions.
                            $chosen = $color->sizes->modelKeys();
                        }
                        $color->sizes()->sync($color->sizes_restricted ? $chosen : $availableSizes->modelKeys());
                    }
                }
            });
        } catch (Throwable $error) {
            if ($newFile) {
                Storage::disk('local')->delete($newFile);
            }
            throw $error;
        }
        if ($oldFile && $oldFile !== $product->datasheet_path) {
            Storage::disk('local')->delete($oldFile);
        }

        return $product;
    }

    private function structuredColors(array $colors): array
    {
        $rows = [];
        $seen = [];
        foreach ($colors as $index => $color) {
            $name = trim($color['name']);
            $code = trim($color['code'] ?? '');
            if ($code === '') {
                $code = $name;
            }
            $key = mb_strtolower($code);
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['colors.'.$index.'.code' => 'Codice colore duplicato: '.$code]);
            }
            $seen[$key] = true;
            if ($name === '') {
                throw ValidationException::withMessages(['colors.'.$index.'.name' => 'Inserisci il nome del colore.']);
            }
            $row = ['code' => $code, 'name' => $name, 'hex' => ! empty($color['hex']) ? strtoupper($color['hex']) : null, 'sort_order' => count($rows), 'input_index' => $index];
            if (array_key_exists('sizes_restricted', $color)) {
                $row['sizes_restricted'] = (bool) $color['sizes_restricted'];
                $row['matrix_present'] = true;
                $row['sizes'] = array_map('trim', $color['sizes'] ?? []);
                $keys = array_map(fn ($size) => mb_strtolower($size), $row['sizes']);
                if (in_array('', $keys, true) || count(array_unique($keys)) !== count($keys)) {
                    throw ValidationException::withMessages(['colors.'.$index.'.sizes' => 'Seleziona taglie valide e senza duplicati per questo colore.']);
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function structuredSizes(array $sizes): array
    {
        $rows = [];
        $seen = [];
        foreach ($sizes as $index => $size) {
            $name = trim($size);
            $key = mb_strtolower($name);
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['sizes.'.$index => 'Taglia duplicata: '.$name]);
            }
            $seen[$key] = true;
            $rows[] = ['name' => $name, 'sort_order' => count($rows)];
        }

        return $rows;
    }

    private function colors(string $text): array
    {
        $rows = [];
        $seen = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $code = $parts[0];
            $name = $parts[1] ?? $code;
            $hex = ($parts[2] ?? '') !== '' ? strtoupper($parts[2]) : null;
            if (count($parts) > 3 || $code === '' || $name === '' || mb_strlen($code) > 100 || mb_strlen($name) > 100 || ($hex !== null && ! preg_match('/^#[0-9A-F]{6}$/', $hex))) {
                throw ValidationException::withMessages(['colors_text' => 'Inserisci un colore per riga: codice | nome | #RRGGBB. Il campione esadecimale è facoltativo.']);
            }
            $key = mb_strtolower($code);
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(['colors_text' => 'Codice colore duplicato: '.$code]);
            }
            $seen[$key] = true;
            $rows[] = ['code' => $code, 'name' => $name, 'hex' => $hex, 'sort_order' => count($rows)];
        }
        if (count($rows) > 200) {
            throw ValidationException::withMessages(['colors_text' => 'Puoi inserire al massimo 200 colori per prodotto.']);
        }

        return $rows;
    }

    private function sizes(string $text): array
    {
        $rows = [];
        $seen = [];
        foreach (preg_split('/[,;\r\n]+/u', $text) as $value) {
            $name = trim($value);
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            if (mb_strlen($name) > 50 || isset($seen[$key])) {
                throw ValidationException::withMessages(['sizes_text' => 'Taglia duplicata o troppo lunga: '.$name]);
            }
            $seen[$key] = true;
            $rows[] = ['name' => $name, 'sort_order' => count($rows)];
        }
        if (count($rows) > 100) {
            throw ValidationException::withMessages(['sizes_text' => 'Puoi inserire al massimo 100 taglie per prodotto.']);
        }

        return $rows;
    }
}
