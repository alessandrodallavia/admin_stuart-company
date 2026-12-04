@if ($trackingLead)
    @php
        $conversion = $trackingLead->purchaseConversion;
        $otherOrder = isset($trackingSheetId) && (int) $trackingLead->salesSheets()->min('id') !== (int) $trackingSheetId;
    @endphp
    <section class="mb-16 space-y-12 rounded-10 border border-gray-mid bg-white p-16 text-12 leading-normal" aria-label="Tracciamento acquisto Google">
        <p class="text-12 font-extrabold uppercase">Tracciamento acquisto Google</p>
        @if ($trackingLead->is_training)
            <p class="text-12">Lead di prova: nessun segnale inviato.</p>
        @elseif ($otherOrder)
            <p class="text-12">Ordine successivo: il segnale di acquisizione cliente riguarda solo il primo ordine.</p>
        @else
            <div class="grid min-w-0 grid-cols-1 gap-12 md:grid-cols-2">
                <p class="min-w-0 break-words"><strong>Google Ads:</strong>
                    <span class="mt-4 block">
                        @if ($trackingLead->google_ads_purchase_at)
                            Segnale inviato il {{ $trackingLead->google_ads_purchase_at->format('d/m/Y H:i') }}
                        @elseif (! $trackingLead->gclid)
                            Non inviabile: identificativo clic Google assente
                        @elseif ($trackingLead->google_ads_purchase_status === 'failed')
                            Invio non riuscito
                        @elseif ($conversion?->status === 'review')
                            Arretrato da verificare
                        @else
                            {{ $conversion ? 'In attesa di invio' : 'In attesa del primo pagamento confermato o della sincronizzazione' }}
                        @endif
                    </span>
                </p>
                <p class="min-w-0 break-words"><strong>GA4:</strong>
                    <span class="mt-4 block">
                        @if ($trackingLead->ga4_purchase_sent_at)
                            Richiesta inviata il {{ $trackingLead->ga4_purchase_sent_at->format('d/m/Y H:i') }}
                        @elseif ($trackingLead->ga4_purchase_sent_status === 'expired')
                            Non inviabile: pagamento oltre 72 ore
                        @elseif ($trackingLead->ga4_purchase_sent_status === 'failed')
                            Invio non riuscito
                        @else
                            {{ $conversion?->status === 'review' ? 'Arretrato da verificare' : 'In attesa di invio' }}
                        @endif
                    </span>
                </p>
            </div>
            @if ($conversion?->value !== null)
                <div class="grid min-w-0 grid-cols-1 gap-12 md:grid-cols-2">
                    <p class="min-w-0 break-words"><strong>Valore primo ordine:</strong><span class="mt-4 block">{{ $conversion->currency }} {{ number_format((float) $conversion->value, 2, ',', '.') }}</span></p>
                    <p class="min-w-0 break-words"><strong>Pagamento originale:</strong><span class="mt-4 block">{{ $conversion->occurred_at?->format('d/m/Y H:i') ?? 'Da verificare' }}</span></p>
                </div>
            @endif
            @if (in_array($conversion?->status, ['pending', 'retry', 'processing', 'failed'], true))
                <p class="text-12">{{ match ($conversion->status) { 'processing' => 'Invio in corso.', 'retry' => 'Riprova automatica programmata.', 'failed' => 'Tentativi automatici esauriti: puoi riprovare con il pulsante.', default => 'Invio programmato.' } }}</p>
            @endif
            @if ($conversion?->status === 'retry' && $conversion->next_attempt_at)
                <p class="text-12">Prossimo tentativo: {{ $conversion->next_attempt_at->format('d/m/Y H:i') }}</p>
            @endif
            @if ($trackingLead->google_ads_purchase_error || $trackingLead->ga4_purchase_sent_error || $trackingLead->meta_purchase_error || $conversion?->error)
                <details class="min-w-0 text-12"><summary class="font-semibold">Dettagli invio</summary>
                    <div class="mt-8 space-y-6 break-words">
                    @if ($trackingLead->google_ads_purchase_error)<p>Google Ads: {{ $trackingLead->google_ads_purchase_error }}</p>@endif
                    @if ($trackingLead->ga4_purchase_sent_error)<p>GA4: {{ $trackingLead->ga4_purchase_sent_error }}</p>@endif
                    @if ($trackingLead->meta_purchase_error)<p>Meta: {{ $trackingLead->meta_purchase_error }}</p>@endif
                    @if ($conversion?->error)<p>{{ $conversion->error }}</p>@endif
                    </div>
                </details>
            @endif
            @if ($conversion?->status === 'failed' && auth('admin')->user()?->hasAdminPermission('leads.manage'))
                <form method="POST" action="{{ route('admin.leads.purchase-conversion.retry', $trackingLead) }}" class="m-0">
                    @csrf
                    <button class="text-12 font-bold underline" type="submit">Riprova invio</button>
                </form>
            @endif
            <p class="text-11 leading-normal text-gray">Il pagamento è indipendente dall’invio. La ricezione della richiesta non garantisce l’attribuzione nei report Google.</p>
        @endif
    </section>
@endif
