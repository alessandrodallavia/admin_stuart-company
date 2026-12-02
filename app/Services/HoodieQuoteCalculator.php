<?php

namespace App\Services;

use App\Models\Lead;
use App\Support\CrmHoodieCatalog;
use App\Support\CrmPositionPricing;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class HoodieQuoteCalculator
{
    private array $catalogs = [];

    public function catalog(string $family = 'hoodie'): array
    {
        if (! in_array($family, ['hoodie', 'tshirt'], true)) {
            throw new RuntimeException('Tipo di prodotto non valido.');
        }
        if (isset($this->catalogs[$family])) {
            return $this->catalogs[$family];
        }
        $path = rtrim(config('landing_quote.path'), '/');
        if (! is_file($path.'/config/'.$family.'_calculator.php') || ! is_file($path.'/app/Support/PrintConfiguration.php') || ! is_file($path.'/app/Support/CrmHoodieCatalog.php')) {
            throw new RuntimeException('Listino '.($family === 'hoodie' ? 'felpe' : 'T-shirt').' non disponibile. Verificare il collegamento alla landing.');
        }
        require_once $path.'/app/Support/PrintConfiguration.php';

        require_once $path.'/app/Support/CrmHoodieCatalog.php';
        try {
            return $this->catalogs[$family] = CrmHoodieCatalog::build(require $path.'/config/'.$family.'_calculator.php', false);
        } catch (\Throwable $e) {
            throw new RuntimeException('Catalogo CRM '.($family === 'hoodie' ? 'felpe' : 'T-shirt').' non disponibile. Verificare migrazioni e associazioni.', 0, $e);
        }
    }

    public function defaults(?Lead $lead, string $family = 'hoodie'): array
    {
        $catalog = $this->catalog($family);
        $defaults = ['model' => 'hood', 'quantity' => 20, 'personalization' => 'heart_logo_back_print', 'qualities' => ['economic', 'basic'], 'positions' => []];
        if ($family === 'tshirt') {
            $defaults['model'] = 'tshirt';
        }
        if (! isset($catalog['personalizations'][$defaults['personalization']])) {
            $defaults['personalization'] = array_key_first($catalog['personalizations']) ?? '';
        }
        if (! $lead || ($family === 'hoodie' && ! $lead->isHoodieRequest()) || ($family === 'tshirt' && ($lead->isHoodieRequest() || ! $lead->calculator_used))) {
            return $defaults;
        }
        $savedModel = mb_strtolower((string) $lead->calculator_model);
        foreach ($family === 'hoodie' ? $catalog['models'] : [] as $key => $label) {
            if (str_contains($savedModel, mb_strtolower($label)) || ($key === 'hood' && str_contains($savedModel, 'cappuccio'))) {
                $defaults['model'] = $key;
                break;
            }
        }
        foreach ($catalog['qualities'] ?? $catalog['models'] as $key => $label) {
            if (str_contains($savedModel, mb_strtolower($label))) {
                $defaults['qualities'] = [$key];
                break;
            }
        }
        if ($lead->calculator_quantity >= $catalog['minimum_quantity']) {
            $defaults['quantity'] = (int) $lead->calculator_quantity;
        }
        if (isset($catalog['personalizations'][$lead->calculator_personalization])) {
            $defaults['personalization'] = $lead->calculator_personalization;
        }

        $saved = $lead->calculator_crm_snapshot['positions'] ?? null;
        try {
            $defaults['positions'] = $saved
                ? CrmPositionPricing::decode($catalog, CrmPositionPricing::encode($saved))
                : CrmPositionPricing::decode($catalog, (string) $lead->calculator_personalization);
        } catch (\InvalidArgumentException) {
            $defaults['positions'] = [];
        }

        return $defaults;
    }

    public function generateOrder(array $items, bool $comparison = false): array
    {
        $money = static fn (int $cents): string => 'EUR '.number_format($cents / 100, 2, ',', '.');
        $options = [];
        $combinations = 1;
        foreach ($items as $index => $item) {
            $direct = isset($item['product_id']);
            if ($direct) {
                $directCatalog ??= app(WhatsappCrmQuoteCatalog::class)->build();
                $c = $directCatalog;
                $item['family'] = 'crm';
                $item['model'] = (string) $item['product_id'];
                $item['qualities'] = [$item['model']];
            } else {
                $c = $this->catalog($item['family']);
            }
            $qualities = $c['qualities'] ?? $c['models'];
            if (! in_array($item['model'], $item['family'] === 'tshirt' ? ['tshirt'] : array_map('strval', array_keys($c['models'])), true)
                || $item['quantity'] < $c['minimum_quantity'] || $item['quantity'] > $c['custom_quote_above_quantity']) {
                throw ValidationException::withMessages(["items.$index" => 'Modello o quantità non validi per il prodotto '.($index + 1).'.']);
            }
            $selected = array_unique($item['qualities']);
            $combinations *= count($selected);
            if ($combinations > 30) {
                throw ValidationException::withMessages(['items' => 'Troppe combinazioni: riduci le qualità confrontate (massimo 30 soluzioni).']);
            }
            foreach ($selected as $quality) {
                if (! isset($qualities[$quality])) {
                    throw ValidationException::withMessages(["items.$index.qualities" => 'Qualità non valida.']);
                }
                try {
                    // Load the shared pricing support before calling its multiple-print entry point.
                    require_once rtrim(config('landing_quote.path'), '/').'/app/Support/CrmPositionPricing.php';
                    $quote = CrmPositionPricing::quotePrints($c, $item['family'] === 'tshirt' ? $quality : $item['model'], $quality, $item['prints'], (int) $item['quantity'], $direct);
                } catch (\InvalidArgumentException|RuntimeException $e) {
                    throw ValidationException::withMessages(["items.$index" => 'Prodotto '.($index + 1).': '.$e->getMessage()]);
                }
                $product = $c['crm_products'][$item['family'] === 'tshirt' ? $quality : $item['model']][$quality];
                $options[$index][] = $quote + ['quantity' => (int) $item['quantity'], 'quality' => $quality,
                    'label' => $direct ? (trim($item['quality_label'] ?? '') ?: ($product['quality_label'] ?: 'Non specificata')) : $qualities[$quality], 'product' => $product['code'].' · '.$product['name'],
                    'model_label' => $direct ? (trim($item['model_label'] ?? '') ?: ($product['model_label'] ?: 'Non specificato')) : ($item['family'] === 'tshirt' ? 'T-shirt' : $c['models'][$item['model']])];
            }
        }
        $scenarios = [[]];
        foreach ($options as $rows) {
            $next = [];
            foreach ($scenarios as $scenario) {
                foreach ($rows as $row) $next[] = [...$scenario, $row];
            }
            $scenarios = $next;
        }
        if ($comparison) {
            $scenarios = [];
            foreach ($options as $rows) {
                foreach ($rows as $row) $scenarios[] = [$row];
            }
        }
        $lines = ['Perfetto, grazie!', '', $comparison ? 'Ecco il confronto tra le alternative per il suo progetto (ogni prodotto è una proposta separata):' : 'Ecco il preventivo completo per il suo progetto:', ''];
        $orders = [];
        foreach ($scenarios as $index => $rows) {
            if ($comparison || count($scenarios) > 1) $lines[] = ($comparison ? 'Alternativa ' : 'SOLUZIONE ').($index + 1);
            $calculated = array_sum(array_column($rows, 'calculated_subtotal'));
            $minimum = max(array_column($rows, 'minimum_order_amount'));
            $subtotal = max($calculated, $minimum);
            $vat = (int) round($subtotal * $c['vat_rate'] / 100);
            $shipping = $subtotal + $vat < (int) round($c['free_shipping_threshold_inc_vat'] * 100) ? (int) round($c['shipping_cost'] * 100) : 0;
            foreach ($rows as $rowIndex => $row) {
                $lines[] = ($comparison ? '' : ($rowIndex + 1).'. ').$row['product'];
                $lines[] = 'Modello: '.$row['model_label'];
                $lines[] = 'Qualità: '.$row['label'];
                $lines[] = 'Quantità: '.$row['quantity'].' pezzi';
                $lines[] = 'Personalizzazioni: '.($row['selection_label'] ?: 'Nessuna (prodotto neutro)');
                $lines[] = 'Prezzo: '.$money($row['unit']).' / pz + IVA';
                $lines[] = 'Totale prodotti: '.$money($row['items_subtotal']).' + IVA';
                if ($row['setup_count']) $lines[] = 'Impianti ricamo: '.$row['setup_count'].' · '.$money($row['setup_total']).' + IVA';
                $lines[] = '';
            }
            if ($subtotal > $calculated) {
                $lines[] = 'Importo calcolato per prodotti e lavorazioni: '.$money($calculated).' + IVA';
                $lines[] = 'Minimo d’ordine: '.$money($minimum + (int) round($minimum * $c['vat_rate'] / 100)).' IVA inclusa, spedizione esclusa';
                $lines[] = 'Adeguamento al minimo d’ordine: '.$money($subtotal - $calculated).' + IVA';
                $lines[] = 'Per questa quantità si applica il minimo d’ordine complessivo.';
            }
            $lines[] = 'Imponibile ordine: '.$money($subtotal);
            $lines[] = 'IVA '.$c['vat_rate'].'%: '.$money($vat);
            $lines[] = 'Spedizione: '.($shipping ? $money($shipping).' IVA inclusa' : 'gratuita');
            $lines[] = ($comparison ? 'Totale alternativa, IVA e spedizione incluse: ' : 'Totale ordine, IVA e spedizione incluse: ').$money($subtotal + $vat + $shipping);
            if ($comparison) $lines[] = 'Tempi: spedizione entro '.$rows[0]['shipping_days'].' giorni lavorativi dalla conferma dell’ordine e della grafica; consegna in '.$c['courier_delivery'].' lavorative dalla spedizione.';
            $lines[] = '';
            $orders[] = ['items' => $rows, 'calculated_subtotal' => $calculated, 'subtotal' => $subtotal, 'vat' => $vat, 'shipping' => $shipping, 'total' => $subtotal + $vat + $shipping];
        }
        $days = max(array_map(fn ($rows) => max(array_column($rows, 'shipping_days')), $options));
        if (! $comparison) $lines[] = "Tempi: spedizione entro {$days} giorni lavorativi dalla conferma dell'ordine e della grafica, con consegna normalmente in {$c['courier_delivery']} lavorative dalla spedizione.";
        $lines[] = '';
        $lines[] = 'Se il preventivo è in linea con le sue aspettative, preparerò gratuitamente i mockup e le schede prodotto, così potrà valutare caratteristiche, colori e taglie senza impegno.';

        return ['message' => implode("\n", $lines), 'orders' => $orders, 'comparison' => $comparison];
    }

    public function generate(array $selection): array
    {
        $family = $selection['family'] ?? 'hoodie';
        $c = $this->catalog($family);
        $qualities = $c['qualities'] ?? $c['models'];
        $model = $selection['model'];
        $print = isset($selection['positions']) ? CrmPositionPricing::encode(array_filter($selection['positions'])) : ($selection['personalization'] ?? 'positions:');
        $quantity = (int) $selection['quantity'];
        if ($quantity < $c['minimum_quantity'] || $quantity > $c['custom_quote_above_quantity']) {
            throw ValidationException::withMessages(['quantity' => 'Inserire una quantità da '.$c['minimum_quantity'].' a '.number_format($c['custom_quote_above_quantity'], 0, ',', '.').' pezzi. Oltre questa soglia serve una quotazione dedicata.']);
        }
        $bandKey = null;
        foreach ($c['quantity_bands'] as $key => $band) {
            if ($quantity >= $band['min'] && ($band['max'] === null || $quantity <= $band['max'])) {
                $bandKey = $key;
                break;
            }
        }
        $rows = [];
        foreach ($selection['qualities'] as $quality) {
            try {
                $quote = CrmHoodieCatalog::quote($c, $family === 'tshirt' ? $quality : $model, $quality, $print, $quantity);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages([str_contains($e->getMessage(), 'Prodotto') ? 'qualities' : 'personalization' => $e->getMessage()]);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['qualities' => $e->getMessage()]);
            }
            $unitCents = $quote['unit'];
            $subtotal = $quote['subtotal'];
            $vat = $quote['vat'];
            $shipping = $quote['shipping'];
            $rows[] = ['setup_total' => $quote['setup_total'] ?? 0, 'setup_count' => $quote['setup_count'] ?? 0,
                'items_subtotal' => $quote['items_subtotal'] ?? $subtotal,
                'calculated_subtotal' => $quote['calculated_subtotal'] ?? $subtotal,
                'minimum_order_amount' => $quote['minimum_order_amount'] ?? 0,
                'minimum_order_amount_inc_vat' => $quote['minimum_order_amount_inc_vat'] ?? 0,
                'minimum_order_applied' => $quote['minimum_order_applied'] ?? false,
                'quality' => $quality, 'label' => $qualities[$quality], 'unit' => $unitCents,
                'subtotal' => $subtotal, 'vat' => $vat, 'shipping' => $shipping, 'total' => $subtotal + $vat + $shipping];
        }
        $shippingDays = $quote['shipping_days'];
        $money = static fn (int $cents): string => 'EUR '.number_format($cents / 100, 2, ',', '.');
        $lines = ['Perfetto, grazie!', '', 'Per il suo progetto le propongo queste soluzioni:', '',
            'Modello: '.($family === 'tshirt' ? 'T-shirt' : $c['models'][$model]), 'Quantità: '.$quantity.' pezzi',
            'Personalizzazioni: '.$quote['selection_label'], ''];
        foreach ($rows as $row) {
            $product = $c['crm_products'][$family === 'tshirt' ? $row['quality'] : $model][$row['quality']];
            $lines[] = $row['label'].' · '.$product['code'].' · '.$product['name'];
            $lines[] = $row['label'].' - '.$money($row['unit']).' / pz + IVA';
            $lines[] = 'Totale '.$quantity.' pz: '.$money($row['items_subtotal']).' + IVA';
            if ($row['setup_count']) {
                $lines[] = 'Impianti ricamo: '.$row['setup_count'].' · costo unico totale '.$money($row['setup_total']).' + IVA';
            }
            if ($row['minimum_order_applied']) {
                $lines[] = 'Imponibile calcolato: '.$money($row['calculated_subtotal']);
                $lines[] = 'Minimo d’ordine applicato: '.$money($row['minimum_order_amount_inc_vat']).' IVA inclusa';
            } elseif ($row['setup_count']) {
                $lines[] = 'Imponibile ordine: '.$money($row['subtotal']);
            }
            $lines[] = 'IVA '.$c['vat_rate'].'%: '.$money($row['vat']);
            $lines[] = 'Spedizione: '.($row['shipping'] === 0 ? 'gratuita' : $money($row['shipping']).' IVA inclusa');
            $lines[] = 'Totale ordine, IVA e spedizione incluse: '.$money($row['total']);
            $lines[] = '';
        }
        $lines[] = 'La spedizione è gratuita da '.$money((int) round($c['free_shipping_threshold_inc_vat'] * 100)).' IVA inclusa di prodotti; sotto questa soglia costa '.$money((int) round($c['shipping_cost'] * 100)).' IVA inclusa.';
        $lines[] = '';
        $lines[] = "Tempi: spedizione entro {$shippingDays} giorni lavorativi dalla conferma dell'ordine e della grafica, con consegna normalmente in {$c['courier_delivery']} lavorative dalla spedizione.";
        $lines[] = '';
        $lines[] = 'Per confrontare altre quantità o configurazioni:';
        $lines[] = 'Calcola il tuo prezzo -> https://stuart-company.com/'.($family === 'hoodie' ? 'felpe-personalizzate' : '').'#calcolatore-prezzo';
        $lines[] = '';
        $lines[] = 'Se il prezzo è in linea con le sue aspettative, preparerò gratuitamente il mockup '.($family === 'hoodie' ? 'della felpa scelta' : 'della T-shirt scelta').' e le invierò la scheda prodotto, così potrà valutarne caratteristiche, colori e taglie senza alcun impegno.';

        return ['family' => $family, 'message' => implode("\n", $lines), 'quotes' => $rows, 'band' => $bandKey];
    }
}
