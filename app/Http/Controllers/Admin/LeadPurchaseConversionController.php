<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadPurchaseConversion;
use Illuminate\Http\RedirectResponse;

class LeadPurchaseConversionController extends Controller
{
    public function retry(Lead $lead): RedirectResponse
    {
        abort_if($lead->is_training, 422);
        LeadPurchaseConversion::where('lead_id', $lead->id)->where('status', 'failed')
            ->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => null, 'error' => null]);

        return back()->with('status', 'Riprova programmata. Gli invii già riusciti non saranno ripetuti.');
    }
}
