<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CrmProductAttributeOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CrmProductAttributeController extends Controller
{
    public function index()
    {
        $options = CrmProductAttributeOption::orderBy('kind')->orderBy('sort_order')->orderBy('name')->get();
        foreach ($options as $option) $option->used_count = $option->productsQuery()->count();
        return view('admin.crm-catalog.attributes', ['groups' => CrmProductAttributeOption::TYPES, 'options' => $options->groupBy('kind')]);
    }

    public function store(Request $request)
    {
        $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(CrmProductAttributeOption::TYPES))],
            'name' => ['required', 'string', 'max:100', Rule::unique('crm_product_attribute_options')->where('kind', $request->input('kind'))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        CrmProductAttributeOption::create([...$data, 'sort_order' => $data['sort_order'] ?? 0, 'is_active' => true]);
        return back()->with('status', 'Opzione aggiunta.');
    }

    public function update(Request $request, CrmProductAttributeOption $attributeOption)
    {
        DB::transaction(function () use ($request, $attributeOption) {
            $option = CrmProductAttributeOption::whereKey($attributeOption->id)->lockForUpdate()->firstOrFail();
            $request->merge(['name' => is_string($request->input('name')) ? trim($request->input('name')) : $request->input('name')]);
            $data = $request->validate([
                'name' => ['required', 'string', 'max:100', Rule::unique('crm_product_attribute_options')->where('kind', $option->kind)->ignore($option->id)],
                'sort_order' => ['required', 'integer', 'min:0', 'max:100000'], 'is_active' => ['required', 'boolean'],
            ]);
            if ($data['name'] !== $option->name) {
                if ($option->kind === 'usage') {
                    foreach ($option->productsQuery()->lockForUpdate()->get() as $product) {
                        $product->update(['catalog_usage' => array_values(array_unique(array_map(fn ($value) => $value === $option->name ? $data['name'] : $value, $product->catalog_usage ?? [])))]);
                    }
                } else {
                    $option->productsQuery()->update([CrmProductAttributeOption::COLUMNS[$option->kind] => $data['name']]);
                }
            }
            $option->update($data);
        });
        return back()->with('status', 'Opzione aggiornata.');
    }

    public function destroy(CrmProductAttributeOption $attributeOption)
    {
        DB::transaction(function () use ($attributeOption) {
            $option = CrmProductAttributeOption::whereKey($attributeOption->id)->lockForUpdate()->firstOrFail();
            if ($option->productsQuery()->exists()) throw ValidationException::withMessages(['attribute' => 'Questa opzione è usata da prodotti: disattivala oppure assegna prima un altro valore ai prodotti.']);
            $option->delete();
        });
        return back()->with('status', 'Opzione eliminata.');
    }
}
