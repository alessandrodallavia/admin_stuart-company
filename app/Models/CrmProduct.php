<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CrmProduct extends Model
{
    protected $fillable = ['code', 'name', 'slug', 'unit_cost', 'is_active', 'crm_brand_id', 'crm_product_category_id', 'is_visible_on_site', 'supplier_product_url', 'datasheet_path', 'datasheet_filename', 'catalog_model', 'catalog_gender', 'catalog_fit', 'catalog_range', 'catalog_composition', 'catalog_dye', 'catalog_weight_gsm', 'catalog_usage', 'catalog_size_chart', 'catalog_description', 'catalog_cover_path'];

    protected $casts = ['catalog_size_chart' => 'array', 'catalog_usage' => 'array', 'catalog_weight_gsm' => 'integer', 'unit_cost' => 'decimal:4', 'is_active' => 'boolean', 'is_visible_on_site' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (CrmProduct $product) {
            if ($product->slug) {
                return;
            }
            $base = substr(Str::slug($product->name.'-'.$product->code), 0, 240);
            if (! preg_match('/[a-z]/', $base)) {
                $base = 'prodotto-'.$base;
            }
            $base = rtrim($base, '-');
            $slug = $base;
            for ($suffix = 2; static::where('slug', $slug)->exists(); $suffix++) {
                $slug = $base.'-'.$suffix;
            }
            $product->slug = $slug;
        });
    }

    public function missingCatalogInformation(): array
    {
        $missing = [];
        if ($this->colors->isEmpty()) $missing[] = 'Colori';
        if ($this->sizes->isEmpty()) $missing[] = 'Taglie';
        if ($this->colors->isEmpty()) $missing[] = 'Immagini prodotto';
        foreach ($this->colors as $color) {
            if (blank($color->code)) $missing[] = 'Codice colore: '.($color->name ?: 'colore senza nome');
            $sides = [];
            if (blank($color->mockup_front_path)) $sides[] = 'fronte';
            if (blank($color->mockup_back_path)) $sides[] = 'retro';
            if ($sides) $missing[] = 'Immagini '.($color->name ?: $color->code).': '.implode(' e ', $sides);
        }
        foreach (['crm_product_category_id' => 'Categoria', 'crm_brand_id' => 'Brand', 'catalog_model' => 'Modello', 'catalog_gender' => 'Per chi', 'catalog_fit' => 'Vestibilità', 'catalog_range' => 'Fascia prodotto', 'catalog_dye' => 'Tintura e finitura', 'catalog_description' => 'Descrizione'] as $field => $label) {
            if (blank($this->{$field})) $missing[] = $label;
        }
        if (empty($this->catalog_usage)) $missing[] = 'Utilizzi';
        $chart = $this->catalog_size_chart ?? [];
        $hasSizeChart = collect($chart['rows'] ?? $chart)->contains(function ($row) use ($chart) {
            if (! is_array($row) || blank($row['size'] ?? null)) return false;
            $measurements = isset($chart['rows'])
                ? array_intersect_key($row['values'] ?? [], $chart['columns'] ?? [])
                : array_intersect_key($row, array_flip(['width', 'length', 'sleeve']));

            return collect($measurements)->contains(fn ($value) => filled($value));
        });
        if (! $hasSizeChart) $missing[] = 'Guida taglie';
        if (blank($this->catalog_composition) && ! $this->supplierDetails->contains(fn ($detail) => filled($detail->composition))) $missing[] = 'Composizione';
        if (! $this->catalog_weight_gsm && ! $this->supplierDetails->contains(fn ($detail) => $detail->weight_gsm > 0)) $missing[] = 'Grammatura';

        return $missing;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CrmProductCategory::class, 'crm_product_category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(CrmBrand::class, 'crm_brand_id');
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(CrmSupplier::class, 'crm_product_supplier')->orderBy('name');
    }

    public function colors(): HasMany
    {
        return $this->hasMany(CrmProductColor::class)->orderBy('sort_order')->orderBy('id');
    }

    public function sizes(): HasMany
    {
        return $this->hasMany(CrmProductSize::class)->orderBy('sort_order')->orderBy('id');
    }

    public function supplierDetails(): HasMany
    {
        return $this->hasMany(CrmProductSupplierDetail::class);
    }

    public function priceTiers(): HasMany
    {
        return $this->hasMany(CrmProductPriceTier::class)->orderBy('min_quantity');
    }
}
