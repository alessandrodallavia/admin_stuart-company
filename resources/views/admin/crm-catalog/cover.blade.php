@php
    $coverOptions = $catalogProduct?->colors->flatMap(function ($color) {
        return collect(['front' => 'Fronte', 'back' => 'Retro'])->map(function ($label, $side) use ($color) {
            $path = $color->{'mockup_'.$side.'_path'};
            return $path ? ['path' => $path, 'label' => $color->name.' · '.$label, 'url' => route('admin.crm-catalog.mockup-assets.show', ['path' => $path])] : null;
        })->filter()->values();
    })->unique('path')->values()->all() ?? [];
    $coverValue = $restore ? old('catalog_cover_path', '') : ($catalogProduct?->catalog_cover_path ?? '');
@endphp
<section class="catalog-form-section" x-data="{ selected: @js($coverValue), photos: @js($coverOptions) }">
    <div class="catalog-form-section-title"><h3>Copertina scheda PDF</h3><p>Scegli la foto principale della scheda tra i fronti e i retri associati ai colori del prodotto.</p></div>
    <div class="catalog-form-grid">
        <label class="catalog-field"><span>Immagine di copertina</span><select name="catalog_cover_path" x-model="selected"><option value="">Automatica · prima foto frontale</option>@foreach($coverOptions as $photo)<option value="{{ $photo['path'] }}" @selected($coverValue === $photo['path'])>{{ $photo['label'] }}</option>@endforeach</select><small>Per aggiungere altre foto usa la gestione “Mockup per colore”.</small></label>
        <div x-show="selected" x-cloak><img :src="photos.find(photo => photo.path === selected)?.url || ''" alt="Anteprima copertina PDF" style="width:140px;height:160px;object-fit:contain"></div>
    </div>
    @error('catalog_cover_path')<p class="catalog-help">{{ $message }}</p>@enderror
</section>
