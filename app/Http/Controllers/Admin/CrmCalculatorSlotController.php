<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CrmCalculatorSlot;
use App\Models\CrmCalculatorGroup;
use App\Models\CrmPrintType;
use App\Models\CrmProduct;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CrmCalculatorSlotController extends Controller
{
    public function index(): View
    {
        return view('admin.crm-catalog.calculator', [
            'slots' => CrmCalculatorSlot::with(['product.priceTiers', 'printTypes'])->orderBy('sort_order')->orderBy('id')->get(),
            'groups' => CrmCalculatorGroup::orderBy('id')->get(),
            'bindings' => DB::table('crm_calculator_landing_groups')->pluck('crm_calculator_group_id', 'landing_key'),
            'landingOptions' => CrmCalculatorGroup::LANDINGS,
            'products' => CrmProduct::orderBy('code')->get(),
            'printTypes' => CrmPrintType::where('is_active', true)->where('technique', '!=', 'setup')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, CrmCalculatorSlot $slot): RedirectResponse
    {
        $data = $request->validate([
            'crm_product_id' => ['nullable', 'integer', 'exists:crm_products,id'],
            'is_enabled_on_site' => ['required', 'boolean'],
            'print_type_ids' => ['prohibited'],
            'model_label' => ['sometimes', 'required', 'string', 'max:100'],
            'quality_label' => ['sometimes', 'required', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'required', 'integer', 'min:0', 'max:9999'],
        ]);
        DB::transaction(function () use ($slot, $data) {
            $locked = CrmCalculatorSlot::whereKey($slot->id)->lockForUpdate()->firstOrFail();
            foreach (['model', 'quality'] as $field) {
                if (isset($data[$field.'_label']) && CrmCalculatorSlot::where('family', $locked->family)
                    ->where($field, '!=', $locked->$field)->get()->contains(fn ($other) => mb_strtolower(trim($other->{$field.'_label'} ?? '')) === mb_strtolower(trim($data[$field.'_label'])))) {
                    throw ValidationException::withMessages([$field.'_label' => 'Questo nome è già usato nel gruppo. Scegli un nome diverso.']);
                }
            }
            $product = isset($data['crm_product_id']) ? CrmProduct::with('priceTiers')->findOrFail($data['crm_product_id']) : null;
            $printIds = $product ? DB::table('crm_product_position_print_type')->where('crm_product_id', $product->id)->pluck('crm_print_type_id')->unique()->all() : [];
            $prints = CrmPrintType::with('priceTiers')->whereIn('id', $printIds)->get();
            if ($prints->contains(fn ($print) => ! $print->is_active)) {
                throw ValidationException::withMessages(['print_type_ids' => 'Seleziona soltanto lavorazioni attive.']);
            }
            if ($data['is_enabled_on_site']) {
                if (! $product || ! $product->is_active || ! $product->is_visible_on_site || $product->priceTiers->isEmpty()) {
                    throw ValidationException::withMessages(['crm_product_id' => 'Per abilitare questa opzione scegli un prodotto attivo, visibile sul sito e con fasce prezzo.']);
                }
                if ($prints->isEmpty() || $prints->contains(fn ($print) => $print->technique !== 'setup' && $print->priceTiers->isEmpty())) {
                    throw ValidationException::withMessages(['print_type_ids' => 'Per abilitare questa opzione configura le personalizzazioni del prodotto per posizione e le relative fasce prezzo.']);
                }
            }
            if ($data['is_enabled_on_site']) {
                foreach ($prints as $print) {
                    if ($print->technique === 'embroidery' || $print->setup_print_type_id) {
                        $setup = CrmPrintType::find($print->setup_print_type_id);
                        if (! $setup || ! $setup->is_active || $setup->technique !== 'setup' || $setup->fixed_price === null) {
                            throw ValidationException::withMessages(['print_type_ids' => 'Configura il prezzo unico dell’impianto richiesto dal ricamo prima di abilitarlo.']);
                        }
                    }
                }
            }
            $locked->fill($data + ['crm_product_id' => null])->save();
            if (isset($data['model_label'])) {
                CrmCalculatorSlot::where('family', $locked->family)->where('model', $locked->model)->update(['model_label' => $data['model_label']]);
            }
            if (isset($data['quality_label'])) {
                CrmCalculatorSlot::where('family', $locked->family)->where('quality', $locked->quality)->update(['quality_label' => $data['quality_label']]);
            }
            // Position associations belong to the product and are edited explicitly on its own page.
        });

        return redirect()->route('admin.crm-catalog.calculator.index')->with('status', 'Associazione salvata.');
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100']]);
        CrmCalculatorGroup::create(['key' => 'group_'.Str::lower(Str::random(12)), 'name' => $data['name']]);

        return back()->with('status', 'Gruppo creato. Aggiungi modelli e qualità, poi scegli le landing che lo useranno.');
    }

    public function updateGroup(Request $request, CrmCalculatorGroup $group): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'default_slot_id' => ['nullable', Rule::exists('crm_calculator_slots', 'id')->where('family', $group->key)],
            'landing_keys' => ['sometimes', 'array'],
            'landing_keys.*' => ['required', 'distinct', Rule::in(array_keys(CrmCalculatorGroup::LANDINGS))],
        ]);
        DB::transaction(function () use ($group, $data) {
            $group->update(['name' => $data['name'], 'default_slot_id' => $data['default_slot_id'] ?? null]);
            DB::table('crm_calculator_landing_groups')->where('crm_calculator_group_id', $group->id)->delete();
            foreach ($data['landing_keys'] ?? [] as $key) {
                DB::table('crm_calculator_landing_groups')->updateOrInsert(['landing_key' => $key], ['crm_calculator_group_id' => $group->id]);
            }
        });

        return back()->with('status', 'Gruppo e landing aggiornati.');
    }

    public function storeSlot(Request $request, CrmCalculatorGroup $group): RedirectResponse
    {
        $data = $request->validate([
            'model_label' => ['required', 'string', 'max:100'],
            'quality_label' => ['required', 'string', 'max:100'],
            'crm_product_id' => ['nullable', 'integer', 'exists:crm_products,id'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);
        $slots = CrmCalculatorSlot::where('family', $group->key)->get();
        $model = $this->associationKey($slots, 'model', $data['model_label']);
        $quality = $this->associationKey($slots, 'quality', $data['quality_label']);
        if (! $model || ! $quality || strlen($model) > 30 || strlen($quality) > 30) {
            throw ValidationException::withMessages(['model_label' => 'Usa nomi di modello e qualità più brevi, con lettere o numeri.']);
        }
        if ($slots->contains(fn ($slot) => $slot->model === $model && $slot->quality === $quality)) {
            throw ValidationException::withMessages(['quality_label' => 'Questo modello ha già questa qualità. Modifica l’associazione esistente.']);
        }
        $slot = new CrmCalculatorSlot($data + ['is_enabled_on_site' => false]);
        $slot->family = $group->key;
        $slot->model = $model;
        $slot->quality = $quality;
        $slot->save();

        return back()->with('status', 'Associazione creata disabilitata. Verifica il prodotto e abilitala da Modifica.');
    }

    private function associationKey($slots, string $field, string $label): string
    {
        $existing = $slots->first(fn ($slot) => mb_strtolower(trim($slot->{$field.'_label'} ?? '')) === mb_strtolower(trim($label)));
        if ($existing) {
            return $existing->$field;
        }
        $key = Str::slug($label);
        if (! $key || strlen($key) > 30) {
            return $key;
        }
        $candidate = $key;
        $suffix = 2;
        while ($slots->contains($field, $candidate)) {
            $ending = '-'.$suffix++;
            $candidate = substr($key, 0, 30 - strlen($ending)).$ending;
        }

        return $candidate;
    }

    public function destroySlot(CrmCalculatorSlot $slot): RedirectResponse
    {
        abort_unless(CrmCalculatorGroup::where('key', $slot->family)->exists(), 422);
        if ($slot->is_enabled_on_site) {
            throw ValidationException::withMessages(['slot' => 'Disabilita prima l’associazione sul sito.']);
        }
        DB::transaction(function () use ($slot) {
            CrmCalculatorGroup::where('default_slot_id', $slot->id)->update(['default_slot_id' => null]);
            $slot->printTypes()->detach();
            $slot->delete();
        });

        return back()->with('status', 'Associazione rimossa. Il prodotto e i listini sono stati conservati.');
    }

    public function destroyGroup(CrmCalculatorGroup $group): RedirectResponse
    {
        if (DB::table('crm_calculator_landing_groups')->where('crm_calculator_group_id', $group->id)->exists()) {
            throw ValidationException::withMessages(['group' => 'Assegna prima le landing a un altro gruppo.']);
        }
        if (CrmCalculatorSlot::where('family', $group->key)->exists()) {
            throw ValidationException::withMessages(['group' => 'Rimuovi prima le associazioni del gruppo.']);
        }
        $group->delete();

        return back()->with('status', 'Gruppo rimosso.');
    }
}
