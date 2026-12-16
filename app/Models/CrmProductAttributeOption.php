<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CrmProductAttributeOption extends Model
{
    public const TYPES = ['gender' => 'Per chi', 'fit' => 'Vestibilità', 'range' => 'Fascia prodotto', 'usage' => 'Utilizzi'];
    public const COLUMNS = ['gender' => 'catalog_gender', 'fit' => 'catalog_fit', 'range' => 'catalog_range', 'usage' => 'catalog_usage'];
    protected $fillable = ['kind', 'name', 'sort_order', 'is_active'];
    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function productsQuery()
    {
        $query = CrmProduct::query();
        return $this->kind === 'usage' ? $query->whereJsonContains('catalog_usage', $this->name) : $query->where(self::COLUMNS[$this->kind], $this->name);
    }
}
