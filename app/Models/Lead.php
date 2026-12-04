<?php

namespace App\Models;

use App\Models\Concerns\TrainingScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Lead extends Model
{
    use TrainingScoped;

    public function isHoodieRequest(): bool
    {
        return str_starts_with((string) $this->cta_origin, 'felpe_')
            || rtrim((string) parse_url((string) $this->landing_page, PHP_URL_PATH), '/') === '/felpe-personalizzate'
            || $this->message === 'Richiesta contatto via email dalla landing felpe.';
    }

    protected $fillable = [

        'uuid',
        'status',
        'name',
        'email',
        'phone',
        'club',
        'city',
        'message',

        'privacy_consent',
        'marketing_consent',

        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_term',
        'utm_content',
        'ad_group',
        'search_term',
        'acquisition_country',
        'acquisition_region',
        'acquisition_channel',
        'attribution_confidence',
        'attribution_note',
        'created_by_admin_user_id',
        'category',
        'lead_category_id',
        'product',
        'quantity',
        'lead_quality',
        'loss_reason',
        'crm_notes',
        'margin_amount',

        'gclid',
        'fbclid',
        'meta_marketing_consent',
        'meta_fbp',
        'meta_fbc',
        'ga_client_id',
        'ga_session_id',

        'landing_page',
        'entry_page',
        'referrer',

        'ip',
        'user_agent',
        'device',
        'cta_origin',
        'calculator_crm_snapshot',
        'calculator_used',
        'calculator_requires_quote',
        'calculator_model',
        'calculator_quantity_band',
        'calculator_quantity',
        'calculator_personalization',
        'calculator_unit_price_ex_vat',
        'calculator_subtotal_ex_vat',
        'calculator_shipping_cost',
        'calculator_total_inc_vat',
        'calculator_shipping_days',
        'calculator_whatsapp_click',
        'live_mockup_used',
        'live_mockup_color',
        'live_mockup_front_file',
        'live_mockup_back_file',
        'live_mockup_sleeve_file',
        'live_mockup_sleeve_left_file',
        'live_mockup_sleeve_right_file',
        'live_mockup_configured_at',
        'live_mockup_whatsapp_click',
        'is_training',
        'training_owner_id',
        'training_scenario',

        'pipeline_lead_id',
        'payment_link',
        'payment_checkout_token',
        'stripe_customer_id',
        'quote_amount',
        'payment_amount',
        'billing_customer_type',
        'billing_name',
        'billing_email',
        'billing_phone',
        'billing_tax_code',
        'billing_vat_number',
        'billing_recipient_code',
        'billing_pec',
        'billing_address_line1',
        'billing_address_line2',
        'billing_postal_code',
        'billing_city',
        'billing_province',
        'billing_country',
        'billing_completed_at',
        'quote_number',
        'quote_pdf_disk',
        'quote_pdf_path',
        'quote_pdf_filename',
        'quote_pdf_mime_type',
        'quote_pdf_size',
        'quote_pdf_uploaded_at',
        'whatsapp_conversation_id',
        'google_ads_whatsapp_conversion_sent_at',
        'google_ads_whatsapp_conversion_status',
        'google_ads_whatsapp_conversion_error',
        'google_ads_quote_sent_at',
        'google_ads_quote_sent_status',
        'google_ads_quote_sent_error',
        'google_ads_payment_link_sent_at',
        'google_ads_payment_link_sent_status',
        'google_ads_payment_link_sent_error',
        'google_ads_purchase_at',
        'google_ads_purchase_status',
        'google_ads_purchase_error',
        'ga4_quote_sent_at',
        'ga4_quote_sent_status',
        'ga4_quote_sent_error',
        'ga4_payment_link_sent_at',
        'ga4_payment_link_sent_status',
        'ga4_payment_link_sent_error',
        'ga4_purchase_sent_at',
        'ga4_purchase_sent_status',
        'ga4_purchase_sent_error',
        'meta_contact_sent_at',
        'meta_contact_status',
        'meta_contact_error',
        'meta_lead_sent_at',
        'meta_lead_status',
        'meta_lead_error',
        'meta_initiate_checkout_sent_at',
        'meta_initiate_checkout_status',
        'meta_initiate_checkout_error',
        'meta_purchase_sent_at',
        'meta_purchase_status',
        'meta_purchase_error',
        'email_welcome_sent_at',
        'email_welcome_status',
        'email_welcome_error',
        'whatsapp_payment_thank_you_sent_at',
        'whatsapp_payment_thank_you_status',
        'whatsapp_payment_thank_you_error',
    ];

    protected $casts = [
        'privacy_consent' => 'boolean',
        'marketing_consent' => 'boolean',
        'calculator_crm_snapshot' => 'array',
        'calculator_used' => 'boolean',
        'calculator_requires_quote' => 'boolean',
        'calculator_whatsapp_click' => 'boolean',
        'live_mockup_used' => 'boolean',
        'live_mockup_configured_at' => 'datetime',
        'live_mockup_whatsapp_click' => 'boolean',
        'is_training' => 'boolean',
        'meta_marketing_consent' => 'boolean',
        'quote_amount' => 'decimal:2',
        'payment_amount' => 'decimal:2',
        'quantity' => 'decimal:2',
        'margin_amount' => 'decimal:2',
        'billing_completed_at' => 'datetime',
        'quote_pdf_uploaded_at' => 'datetime',
        'google_ads_whatsapp_conversion_sent_at' => 'datetime',
        'google_ads_quote_sent_at' => 'datetime',
        'google_ads_payment_link_sent_at' => 'datetime',
        'google_ads_purchase_at' => 'datetime',
        'ga4_quote_sent_at' => 'datetime',
        'ga4_payment_link_sent_at' => 'datetime',
        'ga4_purchase_sent_at' => 'datetime',
        'meta_contact_sent_at' => 'datetime',
        'meta_lead_sent_at' => 'datetime',
        'meta_initiate_checkout_sent_at' => 'datetime',
        'meta_purchase_sent_at' => 'datetime',
        'email_welcome_sent_at' => 'datetime',
        'whatsapp_payment_thank_you_sent_at' => 'datetime',
    ];

    public function whatsappConversation(): BelongsTo
    {
        return $this->belongsTo(WhatsappConversation::class);
    }

    public function linkedWhatsappConversation(): HasOne
    {
        return $this->hasOne(WhatsappConversation::class);
    }

    public function emailConversations(): HasMany
    {
        return $this->hasMany(EmailConversation::class);
    }

    public function quotePdfs(): HasMany
    {
        return $this->hasMany(LeadQuotePdf::class)->latest('uploaded_at')->latest();
    }

    public function categoryOption(): BelongsTo
    {
        return $this->belongsTo(LeadCategory::class, 'lead_category_id');
    }

    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_user_id');
    }

    public function purchaseConversion(): HasOne
    {
        return $this->hasOne(LeadPurchaseConversion::class);
    }

    public function salesSheet(): HasOne
    {
        return $this->hasOne(LeadSalesSheet::class)->latestOfMany();
    }

    public function salesSheets(): HasMany
    {
        return $this->hasMany(LeadSalesSheet::class)->latest('id');
    }

    public function getLossReasonLabelAttribute(): ?string
    {
        if (! $this->loss_reason) {
            return null;
        }

        return [
            'price' => 'Prezzo',
            'quantity' => 'Quantità insufficiente',
            'competitor' => 'Concorrente',
            'delivery_time' => 'Tempi di consegna',
            'no_response' => 'Nessuna risposta',
            'cancelled' => 'Progetto annullato',
            'duplicate' => 'Duplicato',
            'invalid' => 'Non valido / spam',
        ][$this->loss_reason] ?? $this->loss_reason;
    }
}
