@php
    $storedChart = $catalogProduct?->catalog_size_chart ?? [];
    $legacyColumns = ['width' => 'Larghezza', 'length' => 'Lunghezza', 'sleeve' => 'Manica'];
    $legacyKeys = array_keys(array_filter($legacyColumns, fn ($label, $key) => collect($storedChart)->contains(fn ($row) => is_array($row) && filled($row[$key] ?? null)), ARRAY_FILTER_USE_BOTH));
    $chartColumns = $restore ? old('size_chart_columns', []) : ($storedChart['columns'] ?? array_values(array_intersect_key($legacyColumns, array_flip($legacyKeys))));
    $chartRows = $restore ? old('catalog_size_chart', []) : ($storedChart['rows'] ?? collect($storedChart)->map(fn ($row) => ['size' => $row['size'], 'values' => array_map(fn ($key) => $row[$key] ?? '', $legacyKeys)])->all());
@endphp
<section class="catalog-form-section" x-data="{
    columns: @js(array_values(is_array($chartColumns) ? $chartColumns : [])),
    rows: @js(array_values(is_array($chartRows) ? $chartRows : [])),
    sizes: @js($sizeValues),
    observer: null,
    init() {
        const list = this.$el.closest('form').querySelector('[data-size-list]');
        if (!list) return;
        const sync = () => {
            this.sizes = Array.from(list.querySelectorAll('input[name=&quot;sizes[]&quot;]'), input => input.value);
            this.rows.forEach(row => { if (!this.sizes.includes(row.size)) row.size = ''; });
        };
        this.observer = new MutationObserver(sync);
        this.observer.observe(list, { childList: true, subtree: true });
        this.$nextTick(sync);
    },
    removeColumn(index) { this.columns.splice(index, 1); this.rows.forEach(row => row.values.splice(index, 1)); },
    destroy() { this.observer?.disconnect(); }
}">
    <input type="hidden" name="size_chart_present" value="1">
    <div class="catalog-form-section-title"><h3>Tabella taglie</h3><p>Scegli cosa misurare e inserisci i valori per ciascuna taglia. La tabella sarà riportata nella scheda PDF.</p></div>

    <div class="catalog-chart-step">
        <div class="catalog-chart-step-heading">
            <span class="catalog-chart-step-number" aria-hidden="true">1</span>
            <div><h4>Misure del prodotto</h4><p>Ogni misura diventa una colonna della tabella, ad esempio Mezzo petto, Lunghezza capo o Altezza persona.</p></div>
        </div>
        <div class="catalog-chart-empty" x-show="columns.length === 0">Non hai ancora definito le misure. Inizia con il pulsante “Aggiungi misura”.</div>
        <div class="catalog-chart-list">
            <template x-for="(column, columnIndex) in columns" :key="columnIndex">
                <div class="catalog-chart-measure">
                    <label class="catalog-field"><span x-text="'Nome misura ' + (columnIndex + 1)"></span><input :name="`size_chart_columns[${columnIndex}]`" x-model="columns[columnIndex]" maxlength="60" placeholder="Es. Mezzo petto"></label>
                    <button type="button" class="catalog-button catalog-button-secondary catalog-chart-remove" @click="removeColumn(columnIndex)" :aria-label="'Rimuovi misura ' + (column || columnIndex + 1)">Rimuovi</button>
                </div>
            </template>
        </div>
        <div class="catalog-chart-actions">
            <button type="button" class="catalog-button catalog-button-primary" :disabled="columns.length >= 8" @click="columns.push(''); rows.forEach(row => row.values.push(''))">+ Aggiungi misura</button>
            <span class="catalog-help" x-text="columns.length + ' di 8 misure · valori in cm'"></span>
        </div>
    </div>

    <div class="catalog-chart-step">
        <div class="catalog-chart-step-heading">
            <span class="catalog-chart-step-number" aria-hidden="true">2</span>
            <div><h4>Valori per taglia</h4><p>Aggiungi una riga, seleziona la taglia e compila le misure. Puoi usare valori come 52,5 oppure intervalli come 170-180.</p></div>
        </div>
        <div class="catalog-chart-empty" x-show="columns.length === 0">Definisci prima almeno una misura nel passaggio 1.</div>
        <div class="catalog-chart-empty" x-show="columns.length > 0 && sizes.length === 0">Seleziona prima le taglie del prodotto nella sezione “Taglie disponibili”, qui sopra.</div>
        <div class="catalog-chart-empty" x-show="columns.length > 0 && sizes.length > 0 && rows.length === 0">Nessuna riga inserita. Premi “Aggiungi taglia alla tabella” per compilare la prima.</div>
        <div class="catalog-table-scroll mt-16 rounded-lg border border-slate-200" x-show="columns.length > 0 && rows.length > 0">
            <table class="catalog-table">
                <caption class="sr-only">Misure del prodotto per taglia, in centimetri</caption>
                <thead>
                    <tr>
                        <th scope="col">Taglia</th>
                        <template x-for="(column, columnIndex) in columns" :key="columnIndex">
                            <th scope="col" x-text="(column || 'Misura ' + (columnIndex + 1)) + ' (cm)'"></th>
                        </template>
                        <th scope="col" class="catalog-number">Azioni</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="(row, index) in rows" :key="index">
                        <tr>
                            <td class="min-w-[160px]">
                                <select :name="`catalog_size_chart[${index}][size]`" x-model="row.size" :aria-label="'Taglia della riga ' + (index + 1)">
                                    <option value="">Seleziona taglia</option>
                                    <template x-for="size in sizes" :key="size"><option :value="size" x-text="size" :selected="size === row.size"></option></template>
                                </select>
                            </td>
                            <template x-for="(column, columnIndex) in columns" :key="columnIndex">
                                <td class="min-w-[130px]">
                                    <input type="text" inputmode="decimal" maxlength="30" :name="`catalog_size_chart[${index}][values][${columnIndex}]`" x-model="row.values[columnIndex]" :aria-label="(column || 'Misura ' + (columnIndex + 1)) + ' (cm), taglia ' + (row.size || 'riga ' + (index + 1))" placeholder="Es. 52,5">
                                </td>
                            </template>
                            <td class="catalog-row-actions"><button type="button" class="catalog-button catalog-button-secondary" @click="rows.splice(index, 1)" :aria-label="'Rimuovi taglia ' + (row.size || 'riga ' + (index + 1))">Rimuovi</button></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <div class="catalog-chart-actions">
            <button type="button" class="catalog-button catalog-button-primary" :disabled="sizes.length === 0 || columns.length === 0" @click="rows.push({size: '', values: columns.map(() => '')})">+ Aggiungi taglia alla tabella</button>
            <span class="catalog-help">Scegli tra le taglie già disponibili per questo prodotto.</span>
        </div>
    </div>
    @foreach(['size_chart_columns', 'size_chart_columns.*', 'catalog_size_chart', 'catalog_size_chart.*'] as $errorKey)
        @foreach($errors->get($errorKey) as $messages) @foreach((array) $messages as $message)<p class="catalog-help">{{ $message }}</p>@endforeach @endforeach
    @endforeach
</section>
