<button type="button" data-quote-open class="catalog-button catalog-button-secondary wa-quote-trigger">Prepara preventivo prodotti <span aria-hidden="true">↗</span></button>
<dialog data-hoodie-quote data-url="{{ route('admin.conversations.hoodie-quote.catalog', $selectedConversation) }}" class="catalog-dialog catalog-dialog-wide wa-quote-dialog" aria-labelledby="wa-quote-title">
    <div class="catalog-dialog-shell">
        <header class="catalog-dialog-header"><div><h2 id="wa-quote-title">Prepara preventivo prodotti</h2><p>Scegli i prodotti CRM e controlla il messaggio prima di inserirlo nella chat.</p></div><button type="button" data-quote-close class="catalog-close" aria-label="Chiudi preventivo">×</button></header>
        <div class="catalog-dialog-content catalog-modal-body">
            <p data-quote-status role="status" aria-live="polite" class="wa-quote-status"></p>
            <div class="wa-quote-grid">
                <section class="wa-quote-controls" aria-label="Configurazione del preventivo">
                    <label class="wa-quote-quality-option"><input type="checkbox" data-quote-comparison><span><strong>Confronto</strong><span class="catalog-help">Ogni prodotto è un’alternativa con il proprio totale, minimo d’ordine e spedizione. Nessun totale generale.</span></span></label>
                    <div data-quote-items class="grid gap-24 min-w-0"></div>
                    <button type="button" data-quote-add class="catalog-button catalog-button-secondary">+ Aggiungi prodotto</button>
                    <button type="button" data-quote-generate class="catalog-button catalog-button-primary">Genera messaggio completo</button>
                    <p data-quote-mode-help class="catalog-help">Ogni stampa viene conteggiata separatamente. Spedizione e minimo d’ordine si calcolano sul totale.</p>
                </section>
                <section class="wa-quote-output" aria-label="Anteprima del messaggio">
                    <div data-quote-empty class="wa-quote-empty"><strong>Il preventivo comparirà qui</strong><p>Scegli le opzioni e premi “Genera messaggio”.</p></div>
                    <label data-quote-preview-wrap hidden class="catalog-field"><span>Anteprima messaggio</span><textarea data-quote-preview readonly rows="16"></textarea></label>
                    <button type="button" data-quote-insert hidden disabled class="catalog-button catalog-button-primary">Inserisci nella chat</button>
                    <p class="catalog-help">Il testo verrà inserito nel campo messaggio. Potrai modificarlo prima di inviarlo.</p>
                </section>
            </div>
        </div>
    </div>
</dialog>

@push('scripts')
<script>
(() => {
    const panel = document.querySelector('[data-hoodie-quote]');
    if (!panel) return;
    const find = (name) => panel.querySelector(`[data-quote-${name}]`);
    const status = find('status');
    const trigger = document.querySelector('[data-quote-open]');
    let inserted = false;
    const generate = find('generate');
    const insert = find('insert');
    const preview = find('preview');
    const items = [];
    let revision = 0;
    let pending = 0;
    const invalidate = () => {
        revision++;
        insert.disabled = true;
        insert.hidden = true;
        find('preview-wrap').hidden = true;
        find('empty').hidden = false;
        status.textContent = '';
    };
    find('comparison').addEventListener('change', () => {
        invalidate();
        find('mode-help').textContent = find('comparison').checked
            ? 'Confronto attivo: totale, minimo d’ordine e spedizione sono calcolati separatamente per ogni prodotto.'
            : 'Ogni stampa viene conteggiata separatamente. Spedizione e minimo d’ordine si calcolano sul totale.';
    });
    const errorText = data => Object.values(data.errors || {}).flat().join(' ') || data.message || 'Impossibile preparare il preventivo.';
    const positions = {front: 'Fronte', back: 'Retro', sleeve_left: 'Manica sinistra', sleeve_right: 'Manica destra'};
    const button = (text, action) => {
        const el = document.createElement('button'); el.type = 'button';
        el.className = 'catalog-button catalog-button-secondary'; el.textContent = text;
        el.addEventListener('click', action); return el;
    };
    const field = (parent, text, control) => {
        const label = document.createElement('label'); label.className = 'catalog-field';
        const span = document.createElement('span'); span.textContent = text;
        label.append(span, control); parent.append(label); return control;
    };
    const select = choices => {
        const el = document.createElement('select');
        for (const [value, text] of Object.entries(choices)) el.add(new Option(text, value));
        return el;
    };
    const render = () => {
        find('items').replaceChildren();
        items.forEach((item, index) => {
            const section = document.createElement('fieldset'); section.className = 'wa-quote-product grid min-w-0 gap-16 rounded-10 border border-gray-mid p-16';
            const legend = document.createElement('legend'); legend.className = 'px-4 text-14 font-semibold leading-normal'; legend.textContent = 'Prodotto ' + (index + 1); section.append(legend);
            const productFields = document.createElement('div'); productFields.className = 'grid min-w-0 grid-cols-1 gap-16 sm:grid-cols-2'; section.append(productFields);
            const search = document.createElement('input'); search.type = 'search'; search.placeholder = 'Cerca per codice o nome'; search.value = item.search || '';
            field(productFields, 'Cerca nel catalogo CRM', search).closest('label').classList.add('sm:col-span-2');
            if (item.catalog) {
                const c = item.catalog;
                const products = field(productFields, 'Prodotto', select({'': 'Seleziona un prodotto'}));
                products.closest('label').classList.add('sm:col-span-2');
                const filter = () => {
                    products.replaceChildren(new Option('Seleziona un prodotto', ''));
                    for (const p of c.products) {
                        if (String(p.id) === String(item.product_id) || (p.code + ' ' + p.name).toLocaleLowerCase().includes(search.value.trim().toLocaleLowerCase())) products.add(new Option(p.code + ' · ' + p.name + (p.has_prices ? '' : ' · listino mancante'), p.id));
                    }
                    products.value = item.product_id || '';
                };
                filter(); search.addEventListener('input', () => { item.search = search.value; filter(); });
                products.addEventListener('change', () => { item.product_id = products.value; item.prints = []; item.model_label = null; item.quality_label = null; invalidate(); render(); });
                const product = c.products.find(p => String(p.id) === String(item.product_id));
                for (const [key, caption] of [['model_label', 'Modello'], ['quality_label', 'Qualità']]) {
                    const input = document.createElement('input'); input.type = 'text'; input.maxLength = 255;
                    input.value = item[key] ?? product?.[key] ?? ''; input.placeholder = caption === 'Qualità' ? 'Es. Basic, Premium, Organic' : 'Es. Cappuccio, Zip, Girocollo, T-shirt';
                    if (key === 'model_label') {
                        const suggestions = document.createElement('datalist'); suggestions.id = 'quote-model-options-' + index;
                        for (const name of ['Cappuccio', 'Zip', 'Girocollo', 'T-shirt', 'Polo', 'Giacca', 'Softshell', 'Gilet', 'Pantaloni', 'Pantaloncini', 'Cappellino']) suggestions.append(new Option(name, name));
                        input.setAttribute('list', suggestions.id); productFields.append(suggestions);
                    }
                    field(productFields, caption, input);
                    input.addEventListener('input', () => { item[key] = input.value; invalidate(); });
                }
                const quantity = document.createElement('input'); quantity.type = 'number'; quantity.step = '1';
                quantity.min = c.minimum_quantity; quantity.value = item.quantity;
                field(productFields, 'Quantità', quantity);
                quantity.addEventListener('input', () => { item.quantity = quantity.value; invalidate(); });
                const allowedPositions = Object.fromEntries(Object.entries(positions).filter(([side]) => Object.keys(product?.positions?.[side] || {}).length));
                const choicesFor = side => product?.positions?.[side] || {};
                item.prints.forEach((print, printIndex) => {
                    const row = document.createElement('div'); row.className = 'grid min-w-0 grid-cols-1 gap-12 rounded-lg border border-gray-mid bg-gray-light p-12';
                    const side = field(row, 'Posizione stampa ' + (printIndex + 1), select(allowedPositions)); side.value = print.position;
                    const types = choicesFor(print.position);
                    const type = field(row, 'Lavorazione', select({'': 'Seleziona lavorazione', ...Object.fromEntries(Object.entries(types).map(([id, t]) => [id, t.label + (t.size ? ' (' + t.size + ')' : '')]))}));
                    type.value = print.print_type_id || '';
                    side.addEventListener('change', () => { print.position = side.value; print.print_type_id = ''; invalidate(); render(); });
                    type.addEventListener('change', () => { print.print_type_id = type.value; invalidate(); render(); });
                    row.append(button('Rimuovi stampa', () => { item.prints.splice(printIndex, 1); invalidate(); render(); }));
                    section.append(row);
                });
                const addPrint = button('+ Aggiungi stampa', () => {
                    if (item.prints.length >= 30) return;
                    if (!Object.keys(allowedPositions).length) return; item.prints.push({position: Object.keys(allowedPositions)[0], print_type_id: ''}); invalidate(); render();
                });
                addPrint.disabled = !Object.keys(allowedPositions).length || item.prints.length >= 30;
                section.append(addPrint);
                const note = document.createElement('p'); note.className = 'catalog-help';
                note.textContent = !product ? 'Seleziona un prodotto dal catalogo.' : !product.has_prices ? 'Listino mancante: configura i prezzi nel catalogo CRM.' : !Object.keys(allowedPositions).length ? 'Nessuna lavorazione abilitata. Puoi preventivare il prodotto neutro.' : 'Senza stampe il prodotto viene preventivato neutro.';
                section.append(note);
                const minimumNote = document.createElement('p'); minimumNote.className = 'catalog-help';
                minimumNote.textContent = 'Qualsiasi quantità da 1 pezzo. Minimo d’ordine complessivo: ' + new Intl.NumberFormat('it-IT', {style: 'currency', currency: 'EUR'}).format(c.minimum_order_amount_inc_vat / 100) + ' IVA inclusa, spedizione esclusa. L’eventuale adeguamento sarà indicato nel messaggio.';
                section.append(minimumNote);
            } else {
                const message = document.createElement('p'); message.textContent = item.error || 'Caricamento listino…'; section.append(message);
                if (item.error) section.append(button('Riprova', () => load(item)));
            }
            section.append(button('Rimuovi prodotto', () => { items.splice(index, 1); invalidate(); render(); }));
            find('items').append(section);
        });
        generate.disabled = pending > 0 || !items.length || items.some(item => !item.catalog);
        find('add').disabled = items.length >= 20;
    };
    const load = async (item) => {
        const version = (item.version || 0) + 1; item.version = version;
        item.catalog = null; item.error = '';
        pending++; invalidate(); render();
        try {
            const url = new URL(panel.dataset.url, window.location.origin);
            url.searchParams.set('scope', 'crm');
            const response = await fetch(url, {headers: {Accept: 'application/json'}});
            const data = await response.json();
            if (!response.ok) throw new Error(errorText(data));
            if (version !== item.version) return;
            item.catalog = data;
        } catch (error) { if (version === item.version) item.error = error.message; }
        finally { pending--; render(); }
    };
    const add = () => { if (items.length >= 20) return; const item = {quantity: 20, prints: [], product_id: ''}; items.push(item); load(item); };
    trigger.addEventListener('click', () => { inserted = false; panel.showModal(); if (!items.length) add(); });
    find('add').addEventListener('click', add);
    find('close').addEventListener('click', () => panel.close());
    panel.addEventListener('click', event => { if (event.target === panel) panel.close(); });
    panel.addEventListener('close', () => { if (inserted) document.getElementById('message-composer')?.focus(); else trigger.focus(); });
    panel.addEventListener('keydown', event => { if (event.key === 'Enter' && event.target.tagName === 'INPUT') event.preventDefault(); });
    generate.addEventListener('click', async () => {
        invalidate();
        if (items.some(item => !item.product_id || item.prints.some(p => !p.print_type_id))) {
            status.textContent = 'Seleziona ogni prodotto e completa tutte le stampe aggiunte.'; return;
        }
        const currentRevision = revision;
        generate.disabled = true; status.textContent = 'Calcolo in corso…';
        try {
            const response = await fetch(panel.dataset.url, {
                method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token())},
                body: JSON.stringify({comparison: find('comparison').checked, items: items.map(item => ({product_id: item.product_id, quantity: item.quantity, prints: item.prints, model_label: item.model_label, quality_label: item.quality_label}))}),
            });
            const data = await response.json();
            if (revision !== currentRevision) return;
            if (!response.ok) throw new Error(errorText(data));
            preview.value = data.message; find('preview-wrap').hidden = false; find('empty').hidden = true;
            insert.disabled = false; insert.hidden = false;
            status.textContent = 'Preventivo completo pronto. Controlla il testo prima di inserirlo nella chat.';
        } catch (error) { if (revision === currentRevision) status.textContent = error.message; }
        finally { render(); }
    });
    insert.addEventListener('click', () => {
        if (insert.disabled) return;
        const composer = document.getElementById('message-composer');
        if (!composer || composer.disabled) {
            status.textContent = 'Seleziona “Messaggio libero” per inserire il preventivo.';
            return;
        }
        const text = composer.value.trim() ? `${composer.value.trim()}\n\n${preview.value}` : preview.value;
        if (composer.maxLength >= 0 && text.length > composer.maxLength) {
            status.textContent = 'Il testo supera il limite della chat. Riduci il messaggio già presente o le qualità confrontate.';
            return;
        }
        composer.value = text;
        composer.dispatchEvent(new Event('input', { bubbles: true }));
        inserted = true;
        panel.close();
        composer.focus();
        insert.disabled = true;
        status.textContent = 'Preventivo inserito nel campo messaggio. Puoi modificarlo e inviarlo quando sei pronto.';
    });
})();
</script>
@endpush
