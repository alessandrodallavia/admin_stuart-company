<?php

namespace App\Console\Commands;

use App\Models\LeadPurchaseConversion;
use App\Services\LeadPurchaseConversionService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SyncLeadPurchaseConversions extends Command
{
    protected $signature = 'crm:sync-purchase-conversions
        {--preview : Elenca gli arretrati senza inviare o modificare dati}
        {--approve= : ID lead storico già verificato da autorizzare}
        {--paid-at= : Data originale ISO del pagamento, richiesta per i vecchi link senza checkout}
        {--value= : Totale ordine verificato, richiesto per i vecchi link senza checkout}';

    protected $description = 'Invia le conversioni acquisto fuori dal checkout, con riprova e anteprima arretrati';

    public function handle(LeadPurchaseConversionService $service): int
    {
        if ($this->option('preview')) {
            $rows = [];
            LeadPurchaseConversion::where('status', 'review')->with('lead')->chunkById(100, function ($records) use ($service, &$rows) {
                foreach ($records as $record) {
                    $lead = $record->lead;
                    if (! $lead) {
                        continue;
                    }
                    $checkout = $service->firstPaidCheckout($lead);
                    $rows[] = [$lead->id, $checkout?->order_number ?? 'Da verificare',
                        ($checkout ? $service->checkoutOrderValue($checkout) : null) ?? 'Da verificare',
                        $checkout?->paid_at?->toIso8601String() ?? 'Da verificare',
                        $lead->google_ads_purchase_at ? 'Già inviato' : ($lead->gclid ? 'Da verificare con Google' : 'GCLID assente'),
                        $lead->ga4_purchase_sent_at ? 'Già inviato' : ($checkout?->paid_at && $checkout->paid_at->gte(now()->subHours(72)) ? 'Entro 72 ore' : 'Fuori finestra / data assente')];
                }
            });
            $this->table(['Lead', 'Ordine', 'Totale', 'Pagamento originale', 'Google Ads', 'GA4'], $rows);

            return self::SUCCESS;
        }

        if ($this->option('approve') !== null) {
            $id = (string) $this->option('approve');
            if (! ctype_digit($id) || (int) $id <= 0) {
                $this->error('ID lead da autorizzare non valido. Nessun invio eseguito.');

                return self::FAILURE;
            }
            $record = LeadPurchaseConversion::where('lead_id', $id)->where('status', 'review')->first();
            if (! $record || ! $record->lead || $record->lead->is_training) {
                $this->error('Nessun arretrato da verificare per questo lead.');

                return self::FAILURE;
            }
            $checkout = $service->firstPaidCheckout($record->lead);
            if ($checkout) {
                $value = $service->checkoutOrderValue($checkout) ?? (is_numeric($this->option('value')) ? (float) $this->option('value') : 0);
                try {
                    $date = $checkout->paid_at ?: ($this->option('paid-at') ? Carbon::parse($this->option('paid-at')) : null);
                } catch (\Throwable) {
                    $this->error('Data originale non valida.');

                    return self::FAILURE;
                }
                $currency = $checkout->currency;
            } else {
                if ($record->lead->status !== 'order_completed' || ! $this->option('paid-at') || ! is_numeric($this->option('value'))) {
                    $this->error('Servono il primo ordine effettivamente pagato oppure data e totale verificati del vecchio link.');

                    return self::FAILURE;
                }
                $value = (float) $this->option('value');
                try {
                    $date = Carbon::parse($this->option('paid-at'));
                } catch (\Throwable) {
                    $this->error('Data originale non valida.');

                    return self::FAILURE;
                }
                $currency = 'EUR';
            }
            if (! $date || $date->isFuture() || $value <= 0 || ($checkout?->payment_type === 'deposit' && $value <= (float) $checkout->total_amount) || $currency !== 'EUR') {
                $this->error('Data originale, totale ordine o valuta da verificare. Nessun invio autorizzato.');

                return self::FAILURE;
            }
            $record->update(['checkout_id' => $checkout?->id, 'value' => $value, 'currency' => $currency,
                'occurred_at' => $date, 'status' => 'pending', 'next_attempt_at' => null, 'error' => null]);
            $this->info('Arretrato autorizzato: verrà elaborato dal prossimo ciclo.');

            return self::SUCCESS;
        }

        if ($this->option('paid-at') !== null || $this->option('value') !== null) {
            $this->error('Data e totale richiedono --approve con un ID lead. Nessun invio eseguito.');

            return self::FAILURE;
        }

        $service->discover();
        LeadPurchaseConversion::whereIn('status', ['pending', 'retry', 'processing'])
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')->limit(50)->get()->each(fn ($record) => $service->process($record));

        return self::SUCCESS;
    }
}
