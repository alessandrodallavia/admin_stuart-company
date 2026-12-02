<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WhatsappConversation;
use App\Services\HoodieQuoteCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

class HoodieQuoteController extends Controller
{
    public function catalog(Request $request, WhatsappConversation $conversation, HoodieQuoteCalculator $calculator): JsonResponse
    {
        abort_unless($conversation->mode === 'manual', 403);
        try {
            if ($request->query('scope') === 'crm') {
                return response()->json(app(\App\Services\WhatsappCrmQuoteCatalog::class)->products());
            }
            $data = $request->validate(['family' => ['nullable', Rule::in(['hoodie', 'tshirt'])]]);
            $family = $data['family'] ?? ($conversation->lead?->calculator_used && ! $conversation->lead->isHoodieRequest() ? 'tshirt' : 'hoodie');
            $c = $calculator->catalog($family);

            return response()->json([
                'personalization_mode' => 'positions',
                'position_catalog' => collect($c['position_catalog'])->map(fn ($models) => collect($models)->map(fn ($entry) => $entry['positions'])),
                'family' => $family,
                'models' => $family === 'tshirt' ? ['tshirt' => 'T-shirt'] : $c['models'], 'qualities' => $c['qualities'] ?? $c['models'],
                'products' => collect($c['crm_products'])->map(fn ($qualities) => collect($qualities)->map(fn ($product) => ['code' => $product['code'], 'name' => $product['name']])),
                'personalizations' => $c['personalizations'], 'personalization_models' => $c['personalization_models'],
                'minimum_quantity' => $c['minimum_quantity'], 'maximum_quantity' => $c['custom_quote_above_quantity'],
                'defaults' => $calculator->defaults($conversation->lead, $family),
            ]);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
    }

    public function preview(Request $request, WhatsappConversation $conversation, HoodieQuoteCalculator $calculator): JsonResponse
    {
        abort_unless($conversation->mode === 'manual', 403);
        try {
            if ($request->has('items')) {
                $data = $request->validate([
                    'comparison' => ['sometimes', 'boolean'],
                    'items' => ['required', 'array', 'min:1', 'max:20'],
                    'items.*.product_id' => ['sometimes', 'required', 'integer', 'min:1'],
                    'items.*.family' => ['required_without:items.*.product_id', Rule::in(['hoodie', 'tshirt'])],
                    'items.*.model' => ['required_without:items.*.product_id', 'string'],
                    'items.*.model_label' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
                    'items.*.quality_label' => ['nullable', 'string', 'max:255', 'not_regex:/[\r\n]/'],
                    'items.*.quantity' => ['required', 'integer', 'min:1'],
                    'items.*.qualities' => ['required_without:items.*.product_id', 'array', 'min:1', 'max:10'],
                    'items.*.qualities.*' => ['required', 'string'],
                    'items.*.prints' => ['present', 'array', 'min:0', 'max:30'],
                    'items.*.prints.*.position' => ['required', Rule::in(['front', 'back', 'sleeve_left', 'sleeve_right'])],
                    'items.*.prints.*.print_type_id' => ['required', 'integer', 'min:1'],
                ]);

                return response()->json($calculator->generateOrder($data['items'], (bool) ($data['comparison'] ?? false)));
            }
            $familyData = $request->validate(['family' => ['nullable', Rule::in(['hoodie', 'tshirt'])]]);
            $family = $familyData['family'] ?? 'hoodie';
            $c = $calculator->catalog($family);
            $qualities = $c['qualities'] ?? $c['models'];
            $data = $request->validate([
                'family' => ['sometimes', Rule::in(['hoodie', 'tshirt'])],
                'model' => ['required', Rule::in($family === 'tshirt' ? ['tshirt'] : array_keys($c['models']))],
                'quantity' => ['required', 'integer', 'min:'.$c['minimum_quantity'], 'max:'.$c['custom_quote_above_quantity']],
                'personalization' => ['nullable', 'string', 'max:100'],
                'positions' => ['sometimes', 'array:front,back,sleeve_left,sleeve_right'],
                'positions.*' => ['nullable', 'integer', 'min:1'],
                'qualities' => ['required', 'array', 'min:1', 'max:'.count($qualities)],
                'qualities.*' => ['required', 'distinct', Rule::in(array_keys($qualities))],
            ], ['quantity.max' => 'Oltre '.number_format($c['custom_quote_above_quantity'], 0, ',', '.').' pezzi serve una quotazione dedicata.']);

            return response()->json($calculator->generate($data));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
    }
}
