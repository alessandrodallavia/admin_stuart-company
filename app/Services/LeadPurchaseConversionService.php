<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadOrderCheckout;
use App\Models\LeadPurchaseConversion;
use App\Models\LeadSalesSheet;
use Illuminate\Support\Facades\Log;

class LeadPurchaseConversionService
{
    public function firstPaidCheckout(Lead $lead): ?LeadOrderCheckout
    {
        $firstOrder = LeadSalesSheet::where('lead_id', $lead->id)->min('id');

        return $firstOrder ? LeadOrderCheckout::where('lead_sales_sheet_id', $firstOrder)
            ->where('lead_id', $lead->id)->where('status', 'paid')
            ->whereIn('payment_type', ['full', 'deposit'])
            ->orderBy('paid_at')->orderBy('id')->first() : null;
    }

    public function checkoutOrderValue(LeadOrderCheckout $checkout): ?float
    {
        $value = (float) $checkout->order_total_amount;
        if ($value <= 0 || ($checkout->payment_type === 'deposit' && $value <= (float) $checkout->total_amount)) {
            return null;
        }

        return $value;
    }

    public function captureCheckout(LeadOrderCheckout $checkout): ?LeadPurchaseConversion
    {
        $lead = $checkout->lead;
        if (! $lead || $lead->is_training) {
            return null;
        }
        $first = $this->firstPaidCheckout($lead);
        if (! $first || ! $first->is($checkout)) {
            return null;
        }
        $checkout = $first;

        return LeadPurchaseConversion::firstOrCreate(['lead_id' => $lead->id], [
            'checkout_id' => $checkout->id,
            'value' => $this->checkoutOrderValue($checkout),
            'currency' => $checkout->currency,
            'occurred_at' => $checkout->paid_at,
            'status' => $checkout->paid_at && $this->checkoutOrderValue($checkout) !== null ? 'pending' : 'review',
        ]);
    }

    // Called after legacy lead updates. No network or queue driver runs here.
    public function captureLegacy(Lead $lead): void
    {
        if ($lead->is_training || $lead->status !== 'order_completed') {
            return;
        }
        $firstSheet = LeadSalesSheet::where('lead_id', $lead->id)->orderBy('id')->first();
        // Modern checkout payments are discovered independently from their saved snapshot.
        if ($firstSheet && $firstSheet->checkouts()->exists()) {
            return;
        }
        $value = $firstSheet ? $firstSheet->vatTotals()['gross'] : (float) ($lead->quote_amount ?: $lead->payment_amount);

        LeadPurchaseConversion::firstOrCreate(['lead_id' => $lead->id], [
            'value' => $value,
            'currency' => 'EUR', 'occurred_at' => now(), 'status' => 'pending',
        ]);
    }

    public function discover(): void
    {
        LeadOrderCheckout::where('status', 'paid')->whereIn('payment_type', ['full', 'deposit'])
            ->whereDoesntHave('lead.purchaseConversion')->with('lead')->chunkById(100, function ($checkouts) {
                foreach ($checkouts as $checkout) {
                    $this->captureCheckout($checkout);
                }
            });

        // A failed legacy capture is recoverable, but its original date needs review.
        Lead::where('status', 'order_completed')->where('is_training', false)
            ->whereDoesntHave('purchaseConversion')->chunkById(100, function ($leads) {
                foreach ($leads as $lead) {
                    LeadPurchaseConversion::firstOrCreate(['lead_id' => $lead->id], ['status' => 'review']);
                }
            });
    }

    public function process(LeadPurchaseConversion $conversion): void
    {
        // Atomic lease prevents concurrent uploads and recovers interrupted attempts.
        $claimed = LeadPurchaseConversion::whereKey($conversion->id)
            ->whereIn('status', ['pending', 'retry', 'processing'])
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->update(['status' => 'processing', 'next_attempt_at' => now()->addMinutes(15)]);
        if (! $claimed) {
            return;
        }
        $conversion->refresh();
        try {
            $lead = $conversion->lead;
            if (! $lead || $lead->is_training) {
                $conversion->update(['status' => 'skipped', 'error' => 'Lead assente o di prova.']);

                return;
            }
            if (! $conversion->occurred_at || $conversion->occurred_at->isFuture() || (float) $conversion->value <= 0 || $conversion->currency !== 'EUR') {
                $conversion->update(['status' => 'review', 'error' => 'Verificare data, totale ordine e valuta.']);

                return;
            }
            app(LeadConversionTrackingService::class)->sendPurchaseConversion($lead, $conversion);
            $lead->refresh();
            $complete = ($lead->ga4_purchase_sent_at || $lead->ga4_purchase_sent_status === 'expired')
                && ($lead->google_ads_purchase_at || ! $lead->gclid)
                && ($lead->meta_purchase_sent_at || ! $lead->meta_marketing_consent);
            if (! $complete) {
                throw new \RuntimeException('Uno o più invii non riusciti: consultare gli esiti delle piattaforme.');
            }
            $conversion->update(['status' => 'sent', 'error' => null, 'next_attempt_at' => null]);
        } catch (\Throwable $exception) {
            $attempts = $conversion->attempts + 1;
            $conversion->update([
                'status' => $attempts >= 8 ? 'failed' : 'retry', 'attempts' => $attempts,
                'next_attempt_at' => $attempts >= 8 ? null : now()->addMinutes(min(360, 2 ** $attempts)),
                'error' => $exception->getMessage(),
            ]);
            Log::warning('Conversione acquisto da riprovare', ['lead_id' => $conversion->lead_id, 'error' => $exception->getMessage()]);
        }
    }
}
