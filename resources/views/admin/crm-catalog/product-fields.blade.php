@php
    $formKey = (string) ($catalogProduct?->id ?? 'new');
    $restore = (string) old('catalog_product_key') === $formKey;
    $categoryValue = $restore ? old('crm_product_category_id') : $catalogProduct?->crm_product_category_id;
    $brandValue = $restore ? old('crm_brand_id') : $catalogProduct?->crm_brand_id;
    $supplierValues = $restore ? old('supplier_ids', []) : ($catalogProduct?->suppliers->modelKeys() ?? []);
    $colorValues = $restore ? old('colors', []) : ($catalogProduct?->colors->map(fn ($color) => ['code' => $color->code, 'name' => $color->name, 'hex' => $color->hex, 'sizes_restricted' => $color->sizes_restricted, 'sizes' => $color->sizes->pluck('name')->all()])->all() ?? []);
    $sizeValues = $restore ? old('sizes', []) : ($catalogProduct?->sizes->pluck('name')->all() ?? []);
    $colorValues = is_array($colorValues) ? array_values($colorValues) : [];
    $sizeValues = is_array($sizeValues) ? array_values($sizeValues) : [];
    $brandSuppliers = $brands->mapWithKeys(fn ($brand) => [(string) $brand->id => $brand->suppliers->modelKeys()]);
@endphp
<input type="hidden" name="metadata_present" value="1"><input type="hidden" name="catalog_product_key" value="{{ $formKey }}">
<section class="catalog-form-section">
    <div class="catalog-form-section-title"><h3>Categoria prodotto</h3><p>Classifica il prodotto nel catalogo ecommerce.</p></div>
    <label class="catalog-field"><span>Categoria</span><select name="crm_product_category_id"><option value="">Non assegnata</option>@foreach($productCategories as $categoryOption)<option value="{{ $categoryOption->id }}" @selected((string) $categoryValue === (string) $categoryOption->id)>{{ $categoryOption->name }} · {{ $categoryOption->slug }}{{ $categoryOption->is_active ? '' : ' (disattivata)' }}</option>@endforeach</select><small>Crea e modifica le voci nella sezione Categorie prodotti.</small></label>
</section>
<section class="catalog-form-section" x-data="{ brand: @js((string) $brandValue), allowed: @js($brandSuppliers) }">
    <div class="catalog-form-section-title"><h3>Brand e fornitori</h3><p>Seleziona i distributori da cui acquisti questo prodotto.</p></div>
    <div class="catalog-form-grid">
        <label class="catalog-field"><span>Brand</span><select name="crm_brand_id" x-model="brand"><option value="">Non specificato</option>@foreach($brands as $brand)<option value="{{ $brand->id }}" @selected((string) $brandValue === (string) $brand->id)>{{ $brand->name }}</option>@endforeach</select><small>Gestisci le associazioni nella sezione Brand.</small></label>
        <fieldset class="catalog-field"><legend>Fornitori del prodotto</legend><div class="catalog-checkbox-list">
            @forelse($suppliers as $supplier)<label class="catalog-check" :class="!(allowed[brand] || []).includes({{ $supplier->id }}) && 'catalog-disabled'"><input type="checkbox" name="supplier_ids[]" value="{{ $supplier->id }}" @checked(in_array($supplier->id, $supplierValues)) :disabled="!(allowed[brand] || []).includes({{ $supplier->id }})"><span>{{ $supplier->name }}</span></label>@empty<p class="catalog-help">Nessun fornitore configurato.</p>@endforelse
        </div><small>Puoi selezionare più fornitori tra quelli associati al brand.</small></fieldset>
    </div>
</section>
<section class="catalog-form-section">
    <div class="catalog-form-section-title"><h3>Attributi per il catalogo ecommerce</h3><p>Questi dati alimentano i filtri del sito. Lascia vuoti gli attributi non applicabili.</p></div>
    <div class="catalog-form-grid">
        @foreach(['model' => 'Modello', 'gender' => 'Per chi', 'fit' => 'Vestibilità', 'range' => 'Fascia prodotto'] as $attribute => $label)
            @php
                $attributeKey = 'catalog_'.$attribute;
                $currentAttribute = $restore ? old($attributeKey) : $catalogProduct?->{$attributeKey};
                $attributeOptions = $attribute === 'model' ? $productCategories->pluck('name')->unique()->values()->all() : $attributeChoices[$attribute];
            @endphp
            <label class="catalog-field"><span>{{ $label }}</span><select name="{{ $attributeKey }}"><option value="">Non specificato</option>@if(filled($currentAttribute) && !in_array($currentAttribute, $attributeOptions, true))<option value="{{ $currentAttribute }}" selected>{{ $currentAttribute }} (valore attuale)</option>@endif @foreach($attributeOptions as $attributeOption)<option value="{{ $attributeOption }}" @selected($currentAttribute === $attributeOption)>{{ $attributeOption }}</option>@endforeach</select></label>
        @endforeach
        @foreach(['composition' => 'Composizione', 'dye' => 'Tintura e finitura'] as $attribute => $label)
            @php $attributeKey = 'catalog_'.$attribute; @endphp
            <label class="catalog-field"><span>{{ $label }}</span><input name="{{ $attributeKey }}" value="{{ $restore ? old($attributeKey) : $catalogProduct?->{$attributeKey} }}" maxlength="255"></label>
        @endforeach
        <label class="catalog-field"><span>Grammatura (g/m²)</span><input name="catalog_weight_gsm" type="number" min="1" max="10000" value="{{ $restore ? old('catalog_weight_gsm') : $catalogProduct?->catalog_weight_gsm }}"><small>Se non compilata, il sito usa la grammatura della scheda fornitore.</small></label>
        @php
            $usageValues = $restore ? old('catalog_usage', []) : ($catalogProduct?->catalog_usage ?? []);
            $usageOptions = array_values(array_unique([...$attributeChoices['usage'], ...$usageValues]));
        @endphp
        <input type="hidden" name="catalog_usage_present" value="1">
        <fieldset class="catalog-field catalog-span-full" x-data="{ selected: @js($usageValues) }"><legend>Utilizzi</legend><details class="catalog-usage-dropdown"><summary x-text="selected.length ? selected.length + ' utilizzi selezionati' : 'Seleziona gli utilizzi'">Seleziona gli utilizzi</summary><div class="catalog-checkbox-list">@foreach($usageOptions as $usageOption)<label class="catalog-check"><input type="checkbox" name="catalog_usage[]" value="{{ $usageOption }}" x-model="selected" @checked(in_array($usageOption, $usageValues, true))><span>{{ $usageOption }}{{ in_array($usageOption, $attributeChoices['usage'], true) ? '' : ' (valore attuale)' }}</span></label>@endforeach</div></details><small>Apri il menu e seleziona uno o più utilizzi.</small></fieldset>
    </div>
</section>
<section class="catalog-form-section">
    <div class="catalog-form-section-title"><h3>Descrizione prodotto</h3><p>Testo mostrato nella pagina prodotto e nella scheda PDF. Le descrizioni già disponibili dai fornitori sono state copiate qui e puoi modificarle liberamente.</p></div>
    <label class="catalog-field"><span>Descrizione</span><textarea name="catalog_description" rows="6" maxlength="10000" placeholder="Descrivi il prodotto, i materiali e i dettagli principali.">{{ $restore ? old('catalog_description') : $catalogProduct?->catalog_description }}</textarea><small>La scheda originale del fornitore resta conservata separatamente. Lascia vuoto per non mostrare una descrizione.</small></label>
</section>
@include('admin.crm-catalog.cover')
@include('admin.crm-catalog.supplier-details')
<section class="catalog-form-section">
    <div class="catalog-form-section-title"><h3>Documenti e riferimenti</h3><p>Conserva la scheda tecnica e il collegamento al prodotto del fornitore.</p></div>
    <div class="catalog-form-grid">
        <label class="catalog-field"><span>Pagina prodotto del fornitore</span><input name="supplier_product_url" type="url" maxlength="2048" value="{{ $restore ? old('supplier_product_url') : $catalogProduct?->supplier_product_url }}" placeholder="https://..."></label>
        <div class="catalog-field"><label class="catalog-field"><span>Scheda tecnica PDF</span><input name="datasheet" type="file" accept="application/pdf,.pdf"><small>Massimo 10 MB. Un nuovo PDF sostituisce quello precedente.</small></label>
            @if($catalogProduct?->datasheet_path)<a href="{{ route('admin.crm-catalog.products.datasheet', $catalogProduct) }}" class="catalog-link">Scarica {{ $catalogProduct->datasheet_filename }}</a><label class="catalog-check"><input type="checkbox" name="remove_datasheet" value="1" @checked($restore && old('remove_datasheet'))><span>Rimuovi scheda attuale</span></label>@endif
        </div>
    </div>
</section>
@include('admin.crm-catalog.variants-editor')
@include('admin.crm-catalog.size-chart')
<section class="catalog-form-section"><label class="catalog-check catalog-visibility"><input type="hidden" name="is_visible_on_site" value="0"><input type="checkbox" name="is_visible_on_site" value="1" @checked($restore ? old('is_visible_on_site') : $catalogProduct?->is_visible_on_site)><span><strong>Abilita visibilità sul sito</strong><small>Per mostrare questo prodotto nel calcolatore e nel configuratore, abilita anche la relativa associazione in “Prodotti per calcolatore”. Se nascosto sul sito, un prodotto attivo resta utilizzabile negli ordini e nei preventivi WhatsApp dell’admin.</small></span></label></section>
