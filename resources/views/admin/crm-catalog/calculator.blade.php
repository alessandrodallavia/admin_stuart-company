@extends('admin.layouts.app')
@section('title', 'Prodotti per calcolatore - Stuart Admin')
@section('page_title', 'Prodotti per calcolatore')
@section('active_nav', 'crm-catalog')
@section('content')
@php
    $canManageCatalog = auth('admin')->user()?->hasAdminPermission('crm_catalog.manage');
    $sections = $groups->map(fn ($group) => (object) ['key' => $group->key, 'name' => $group->name, 'group' => $group]);
    $sections->push((object) ['key' => 'tshirt', 'name' => 'T-shirt', 'group' => null]);
@endphp
<div data-crm-catalog data-restore-dialog="{{ old('catalog_dialog', '') }}" class="catalog-workspace">
    <header class="catalog-page-header">
        <div><p class="catalog-eyebrow">Catalogo CRM</p><h1>Prodotti per calcolatore</h1><p>Organizza i gruppi delle landing felpe, i modelli e le qualità. Ogni combinazione usa il prodotto CRM che scegli.</p></div>
        <div class="catalog-header-actions">
            @if($canManageCatalog)<button type="button" data-catalog-open="new-calculator-group" class="catalog-button catalog-button-primary">Nuovo gruppo felpe</button>@endif
            <a href="{{ route('admin.crm-catalog.index') }}" class="catalog-button catalog-button-secondary">Torna al catalogo</a>
        </div>
    </header>
    <p class="catalog-tax-note">Calcolatore e configuratore mostrano solo associazioni abilitate con prodotti attivi e visibili sul sito. Prezzi, colori, taglie e lavorazioni provengono dal prodotto. Le card editoriali della landing si gestiscono separatamente.</p>
    @foreach($sections as $section)
    @php
        $family = $section->key;
        $group = $section->group;
        $groupSlots = $slots->where('family', $family);
        $restoreNewSlot = $group && old('catalog_dialog') === 'new-slot-'.$group->id;
        $restoreGroup = $group && old('catalog_dialog') === 'group-'.$group->id;
        $groupLandings = $group ? $bindings->filter(fn ($id) => (int) $id === $group->id)->keys() : collect();
    @endphp
    <section class="catalog-surface" style="margin-top:24px" aria-labelledby="heading-{{ $family }}">
        <div class="catalog-section-heading">
            <div><h2 id="heading-{{ $family }}">{{ $section->name }}</h2>
                @if($group)<p>Landing: {{ $groupLandings->map(fn ($key) => $landingOptions[$key])->implode(', ') ?: 'Nessuna - gruppo in preparazione' }}</p>
                @else<p>Associazioni T-shirt esistenti.</p>@endif
            </div>
            @if($canManageCatalog && $group)
            <div class="catalog-header-actions">
                <button type="button" data-catalog-open="new-slot-{{ $group->id }}" class="catalog-button catalog-button-primary">Aggiungi modello / qualità</button>
                <button type="button" data-catalog-open="group-{{ $group->id }}" class="catalog-button catalog-button-secondary">Impostazioni gruppo</button>
            </div>
            @endif
        </div>
        <div class="catalog-table-scroll"><table class="catalog-table">
            <thead><tr><th>Ordine</th><th>Modello e qualità</th><th>Prodotto CRM</th><th>Lavorazioni consentite</th><th>Abilitazione sito</th><th><span class="sr-only">Azioni</span></th></tr></thead>
            <tbody>
            @forelse($groupSlots as $slot)
                <tr>
                    <td>{{ $slot->sort_order }}</td>
                    <td><strong>{{ $slot->label }}</strong>@if($group && (int) $group->default_slot_id === $slot->id)<span class="catalog-secondary">Scelta iniziale</span>@endif</td>
                    <td>@if($slot->product)<strong>{{ $slot->product->code }}</strong><span class="catalog-secondary">{{ $slot->product->name }}</span>@if(!$slot->product->is_active)<span class="catalog-secondary">Prodotto inattivo</span>@elseif(!$slot->product->is_visible_on_site)<span class="catalog-secondary">Prodotto nascosto sul sito</span>@endif @else<span class="catalog-secondary">Da scegliere</span>@endif</td>
                    <td>@if($slot->product)<a class="catalog-button catalog-button-secondary" href="{{ route('admin.crm-catalog.products.personalizations.index', $slot->product) }}">Gestisci fronte, retro e maniche ↗</a>@else<span class="catalog-secondary">Scegli prima il prodotto</span>@endif</td>
                    <td><span class="catalog-badge {{ $slot->is_enabled_on_site ? 'catalog-badge-green' : '' }}">{{ $slot->is_enabled_on_site ? 'Abilitata' : 'Disabilitata' }}</span></td>
                    <td class="catalog-row-actions">@if($canManageCatalog)<button type="button" data-catalog-open="calculator-{{ $slot->id }}" class="catalog-button catalog-button-secondary">Modifica</button>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6">Nessun modello. Aggiungi la prima combinazione di modello, qualità e prodotto.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
    @if($canManageCatalog && $group)
        <datalist id="models-{{ $group->id }}">@foreach($groupSlots->pluck('model_label')->filter()->unique() as $label)<option value="{{ $label }}">@endforeach</datalist>
        <datalist id="qualities-{{ $group->id }}">@foreach($groupSlots->pluck('quality_label')->filter()->unique() as $label)<option value="{{ $label }}">@endforeach</datalist>
        <x-catalog-dialog id="new-slot-{{ $group->id }}" title="Aggiungi modello / qualità" description="Scegli un nome esistente oppure scrivine uno nuovo, per esempio Half Zip e Basic.">
            <form method="POST" action="{{ route('admin.crm-catalog.calculator.slots.store', $group) }}" class="catalog-form">
                @csrf
                <input type="hidden" name="catalog_dialog" value="new-slot-{{ $group->id }}">
                <div class="catalog-modal-body catalog-form-grid">
                    <label class="catalog-field"><span>Modello</span><input name="model_label" list="models-{{ $group->id }}" value="{{ $restoreNewSlot ? old('model_label') : '' }}" maxlength="100" required><small>Ripeti lo stesso nome per aggiungere una qualità a un modello esistente.</small></label>
                    <label class="catalog-field"><span>Qualità</span><input name="quality_label" list="qualities-{{ $group->id }}" value="{{ $restoreNewSlot ? old('quality_label') : '' }}" maxlength="100" required placeholder="Es. Basic, Economic, Organic"></label>
                    <label class="catalog-field catalog-span-full"><span>Prodotto CRM</span><select name="crm_product_id"><option value="">Da scegliere in seguito</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected($restoreNewSlot && (string)old('crm_product_id') === (string)$product->id)>{{ $product->code }} — {{ $product->name }}</option>@endforeach</select></label>
                    <label class="catalog-field"><span>Ordine di visualizzazione</span><input name="sort_order" type="number" min="0" max="9999" value="{{ $restoreNewSlot ? old('sort_order') : ($groupSlots->max('sort_order') ?? 0) + 10 }}" required></label>
                    <p class="catalog-help catalog-span-full">La nuova associazione viene creata disabilitata. Potrai abilitarla dopo aver verificato prodotto, listini e lavorazioni.</p>
                </div>
                <footer class="catalog-modal-footer"><button type="button" data-catalog-close class="catalog-button catalog-button-secondary">Annulla</button><button class="catalog-button catalog-button-primary">Crea associazione</button></footer>
            </form>
        </x-catalog-dialog>
        <x-catalog-dialog id="group-{{ $group->id }}" title="Impostazioni gruppo" description="Scegli le landing che useranno questo gruppo. Una landing può usare un solo gruppo.">
            <form method="POST" action="{{ route('admin.crm-catalog.calculator.groups.update', $group) }}" class="catalog-form">
                @csrf @method('PATCH')
                <input type="hidden" name="catalog_dialog" value="group-{{ $group->id }}">
                <div class="catalog-modal-body catalog-form-grid">
                    <label class="catalog-field catalog-span-full"><span>Nome gruppo</span><input name="name" value="{{ $restoreGroup ? old('name') : $group->name }}" maxlength="100" required></label>
                    <label class="catalog-field catalog-span-full"><span>Scelta iniziale</span><select name="default_slot_id"><option value="">Prima combinazione disponibile</option>@foreach($groupSlots as $option)<option value="{{ $option->id }}" @selected((int)($restoreGroup ? old('default_slot_id') : $group->default_slot_id) === $option->id)>{{ $option->label }}</option>@endforeach</select><small>Se disabilitata, viene scelta la prima combinazione disponibile.</small></label>
                    <fieldset class="catalog-field catalog-span-full"><legend>Landing associate</legend>
                        @foreach($landingOptions as $key => $label)
                        <label class="catalog-check"><input type="checkbox" name="landing_keys[]" value="{{ $key }}" @checked($restoreGroup ? in_array($key, old('landing_keys', [])) : $groupLandings->contains($key))><span>{{ $label }}</span></label>
                        @endforeach
                        <small>Se selezioni una landing assegnata a un altro gruppo, l’associazione viene spostata qui.</small>
                    </fieldset>
                </div>
                <footer class="catalog-modal-footer"><button type="button" data-catalog-close class="catalog-button catalog-button-secondary">Annulla</button><button class="catalog-button catalog-button-primary">Salva gruppo</button></footer>
            </form>
            @if($groupSlots->isEmpty() && $groupLandings->isEmpty())
            <form method="POST" action="{{ route('admin.crm-catalog.calculator.groups.destroy', $group) }}" class="catalog-modal-footer">@csrf @method('DELETE')<button class="catalog-button catalog-button-secondary">Rimuovi gruppo vuoto</button></form>
            @endif
        </x-catalog-dialog>
    @endif
    @endforeach
    @if($canManageCatalog)
    <x-catalog-dialog id="new-calculator-group" title="Nuovo gruppo felpe" description="Le landing attuali non cambiano finché non le associ al nuovo gruppo.">
        <form method="POST" action="{{ route('admin.crm-catalog.calculator.groups.store') }}" class="catalog-form">
            @csrf<input type="hidden" name="catalog_dialog" value="new-calculator-group">
            <div class="catalog-modal-body"><label class="catalog-field"><span>Nome gruppo</span><input name="name" required maxlength="100" value="{{ old('catalog_dialog') === 'new-calculator-group' ? old('name') : '' }}" placeholder="Es. Felpe per gruppi sanitari"></label></div>
            <footer class="catalog-modal-footer"><button type="button" data-catalog-close class="catalog-button catalog-button-secondary">Annulla</button><button class="catalog-button catalog-button-primary">Crea gruppo</button></footer>
        </form>
    </x-catalog-dialog>
    @foreach($slots as $slot)
    @php
        $restoring = old('catalog_dialog') === 'calculator-'.$slot->id;
        $selectedProduct = $restoring ? old('crm_product_id') : $slot->crm_product_id;
    @endphp
    <x-catalog-dialog id="calculator-{{ $slot->id }}" title="{{ $slot->label }}" description="Prezzi e lavorazioni restano quelli del prodotto CRM selezionato.">
        <form method="POST" action="{{ route('admin.crm-catalog.calculator.update', $slot) }}" class="catalog-form">
            @csrf @method('PATCH')
            <input type="hidden" name="catalog_dialog" value="calculator-{{ $slot->id }}">
            <div class="catalog-modal-body catalog-form-grid">
                @if($slot->family !== 'tshirt')
                <label class="catalog-field"><span>Nome modello</span><input name="model_label" value="{{ $restoring ? old('model_label', $slot->model_label) : $slot->model_label }}" maxlength="100" required><small>La modifica vale per tutte le qualità di questo modello nel gruppo.</small></label>
                <label class="catalog-field"><span>Nome qualità</span><input name="quality_label" value="{{ $restoring ? old('quality_label', $slot->quality_label) : $slot->quality_label }}" maxlength="100" required><small>La modifica vale per questa qualità in tutto il gruppo.</small></label>
                <label class="catalog-field"><span>Ordine di visualizzazione</span><input name="sort_order" type="number" min="0" max="9999" value="{{ $restoring ? old('sort_order', $slot->sort_order) : $slot->sort_order }}" required></label>
                @endif
                <label class="catalog-field catalog-span-full"><span>Prodotto del catalogo</span><select name="crm_product_id"><option value="">Da scegliere in seguito</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected((string)$selectedProduct === (string)$product->id)>{{ $product->code }} — {{ $product->name }}{{ !$product->is_active ? ' (inattivo)' : '' }}</option>@endforeach</select></label>
                <div class="catalog-field catalog-span-full"><span>Personalizzazioni per posizione</span><p class="catalog-help">Configura le lavorazioni nella scheda del prodotto.</p>@if($slot->product)<a class="catalog-button catalog-button-secondary" href="{{ route('admin.crm-catalog.products.personalizations.index', $slot->product) }}">Configura posizioni di {{ $slot->product->code }} ↗</a>@endif</div>
                <label class="catalog-field catalog-span-full"><span>Abilitazione sul sito</span><select name="is_enabled_on_site"><option value="0" @selected(!($restoring ? old('is_enabled_on_site') : $slot->is_enabled_on_site))>Disabilitata</option><option value="1" @selected($restoring ? old('is_enabled_on_site') : $slot->is_enabled_on_site)>Abilitata</option></select><small>Richiede prodotto attivo e visibile, prezzi e personalizzazioni configurati. Per i ricami serve anche il prezzo dell’impianto.</small></label>
            </div>
            <footer class="catalog-modal-footer"><button type="button" data-catalog-close class="catalog-button catalog-button-secondary">Annulla</button><button class="catalog-button catalog-button-primary">Salva associazione</button></footer>
        </form>
        @if($slot->family !== 'tshirt' && !$slot->is_enabled_on_site)
        <form method="POST" action="{{ route('admin.crm-catalog.calculator.slots.destroy', $slot) }}" class="catalog-modal-footer">@csrf @method('DELETE')<button class="catalog-button catalog-button-secondary">Rimuovi associazione disabilitata</button></form>
        @endif
    </x-catalog-dialog>
    @endforeach
    @endif
</div>
@endsection
