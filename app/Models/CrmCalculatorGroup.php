<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CrmCalculatorGroup extends Model
{
    protected $fillable = ['key', 'name', 'default_slot_id'];

    public const LANDINGS = [
        'core' => 'Felpe - Core',
        'intento-forte' => 'Felpe - Intento Forte',
        'ricamo' => 'Felpe - Ricamo',
        'medici-sanitari' => 'Felpe - Medici e Sanitari',
        'zip-senza-cappuccio' => 'Felpe - Zip senza cappuccio',
    ];
}
