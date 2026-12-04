<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Lead;
use App\Models\LeadOrderCheckout;
use App\Models\LeadPurchaseConversion;
use App\Models\LeadSalesSheet;
use App\Services\CompleteStripeOrderPayment;
use App\Services\Ga4MeasurementService;
use App\Services\GoogleAdsConversionService;
use App\Services\LeadConversionTrackingService;
use App\Services\LeadPurchaseConversionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class LeadPurchaseConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deposit_is_discovered_without_any_request_from_checkout_and_sends_the_full_order_once(): void
    {
        Http::fake();
        $checkout = $this->checkout('deposit', 300, 1200);
        $this->mock(Ga4MeasurementService::class)->shouldReceive('sendPurchase')->once()
            ->withArgs(fn ($lead, $value, $time) => $lead->id === $checkout->lead_id && $value === 1200.0 && $time->eq($checkout->paid_at));
        $this->mock(GoogleAdsConversionService::class)->shouldReceive('uploadPurchase')->once()
            ->withArgs(fn ($lead, $time, $value) => $lead->id === $checkout->lead_id && $value === 1200.0 && $time->eq($checkout->paid_at))->andReturn([]);

        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $record = LeadPurchaseConversion::sole();
        $this->assertSame('1200.00', $record->value);
        $this->assertSame('sent', $record->status);
        $this->assertNotNull($checkout->lead->fresh()->google_ads_purchase_at);

        $this->checkout('balance', 900, 1200, $checkout->salesSheet);
        $this->checkout('full', 500, 500, null, $checkout->lead);
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertSame(1, LeadPurchaseConversion::count());
        Http::assertNothingSent();
    }

    public function test_full_payment_sends_total_and_google_failure_does_not_change_payment_or_repeat_ga4(): void
    {
        Http::fake();
        $checkout = $this->checkout('full', 1220, 1220);
        $this->mock(Ga4MeasurementService::class)->shouldReceive('sendPurchase')->once();
        $ads = $this->mock(GoogleAdsConversionService::class);
        $ads->shouldReceive('uploadPurchase')->once()->ordered()->andThrow(new \RuntimeException('Google non disponibile'));
        $ads->shouldReceive('uploadPurchase')->once()->ordered()->andReturn([]);
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $record = LeadPurchaseConversion::sole();
        $this->assertSame('retry', $record->status);
        $this->assertSame('paid', $checkout->fresh()->status);
        $this->assertSame('failed', $checkout->lead->fresh()->google_ads_purchase_status);
        $this->assertNotNull($checkout->lead->fresh()->ga4_purchase_sent_at);
        $this->travel(3)->minutes();
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertSame('sent', $record->fresh()->status);
        $this->assertSame('1220.00', $record->fresh()->value);
    }

    public function test_legacy_payment_only_records_work_and_capture_failure_cannot_escape(): void
    {
        Http::fake();
        $lead = Lead::create(['uuid' => Str::uuid(), 'status' => 'order_completed', 'quote_amount' => 1200, 'payment_amount' => 300]);
        $this->mock(GoogleAdsConversionService::class)->shouldNotReceive('uploadPurchase');
        app(LeadConversionTrackingService::class)->trackPurchase($lead);
        app(LeadConversionTrackingService::class)->trackPurchase($lead->fresh());
        $this->assertSame('1200.00', LeadPurchaseConversion::sole()->value);
        $this->assertSame('pending', LeadPurchaseConversion::sole()->status);
        $this->mock(LeadPurchaseConversionService::class)->shouldReceive('captureLegacy')->andThrow(new \RuntimeException('Database temporaneamente non disponibile'));
        app(LeadConversionTrackingService::class)->trackPurchase($lead);
        $this->assertSame('order_completed', $lead->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_second_order_and_balance_alone_do_not_generate_a_conversion(): void
    {
        Http::fake();
        $balance = $this->checkout('balance', 900, 1200);
        $this->checkout('full', 800, 800, null, $balance->lead);
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertSame(0, LeadPurchaseConversion::count());
        Http::assertNothingSent();
    }

    public function test_unknown_payment_date_and_training_leads_are_not_uploaded(): void
    {
        Http::fake();
        $checkout = $this->checkout();
        $checkout->update(['paid_at' => null]);
        $training = $this->checkout();
        $training->lead->update(['is_training' => true]);
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertSame('review', LeadPurchaseConversion::sole()->status);
        Http::assertNothingSent();
    }

    public function test_preview_does_not_upload_or_approve_historical_payments_and_approval_preserves_original_date(): void
    {
        Http::fake();
        $checkout = $this->checkout();
        $checkout->update(['paid_at' => now()->subDays(10)]);
        $record = LeadPurchaseConversion::create(['lead_id' => $checkout->lead_id, 'status' => 'review']);
        $this->artisan('crm:sync-purchase-conversions', ['--preview' => true])->assertSuccessful();
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertSame('review', $record->fresh()->status);
        $this->artisan('crm:sync-purchase-conversions', ['--approve' => $checkout->lead_id])->assertSuccessful();
        $this->assertTrue($record->fresh()->occurred_at->eq($checkout->fresh()->paid_at));
        $this->assertSame('1200.00', $record->fresh()->value);
        Http::assertNothingSent();
    }

    public function test_historical_ga4_outside_window_is_not_retimed_and_ads_receives_original_date(): void
    {
        Http::fake();
        $checkout = $this->checkout();
        $checkout->update(['paid_at' => now()->subDays(10)]);
        $this->mock(Ga4MeasurementService::class)->shouldNotReceive('sendPurchase');
        $this->mock(GoogleAdsConversionService::class)->shouldReceive('uploadPurchase')->once()
            ->withArgs(fn ($lead, $date, $value) => $date->eq($checkout->paid_at) && $value === 1200.0)->andReturn([]);
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertSame('expired', $checkout->lead->fresh()->ga4_purchase_sent_status);
        $this->assertNull($checkout->lead->fresh()->ga4_purchase_sent_at);
        $this->assertSame('sent', LeadPurchaseConversion::sole()->status);
    }

    public function test_active_lease_prevents_parallel_upload_and_interrupted_attempt_is_recovered_automatically(): void
    {
        $checkout = $this->checkout();
        $service = app(LeadPurchaseConversionService::class);
        $record = $service->captureCheckout($checkout);
        $record->update(['status' => 'processing', 'next_attempt_at' => now()->addMinutes(15)]);
        $mock = $this->mock(LeadConversionTrackingService::class);
        $mock->shouldReceive('sendPurchaseConversion')->once()->andReturnUsing(function ($lead) {
            $lead->update(['ga4_purchase_sent_at' => now(), 'google_ads_purchase_at' => now()]);
        });
        $service->process($record);
        $this->assertNull($checkout->lead->fresh()->google_ads_purchase_at);
        $this->travel(16)->minutes();
        $service->process($record);
        $this->assertSame('sent', $record->fresh()->status);
    }

    public function test_ga4_payload_has_full_value_original_timestamp_and_stable_transaction_id(): void
    {
        Http::fake(['*google-analytics.com/*' => Http::response('', 204)]);
        config(['services.ga4.measurement_id' => 'G-TEST', 'services.ga4.api_secret' => 'test']);
        $checkout = $this->checkout('deposit', 300, 1200);
        app(Ga4MeasurementService::class)->sendPurchase($checkout->lead, 1200, $checkout->paid_at);
        Http::assertSent(fn ($request) => (float) $request['events'][0]['params']['value'] === 1200.0
            && $request['timestamp_micros'] === $checkout->paid_at->getTimestampMs() * 1000
            && $request['events'][0]['name'] === 'purchase'
            && $request['events'][0]['params']['transaction_id'] === 'purchase-'.$checkout->lead->uuid);
    }

    public function test_admin_shows_platform_results_and_retry_does_not_run_network_calls(): void
    {
        Http::fake();
        $checkout = $this->checkout();
        $checkout->lead->update(['google_ads_purchase_status' => 'failed', 'google_ads_purchase_error' => 'Errore Google']);
        $record = app(LeadPurchaseConversionService::class)->captureCheckout($checkout);
        $record->update(['status' => 'failed']);
        $admin = AdminUser::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->get(route('admin.checkout-orders.show', $checkout))
            ->assertOk()->assertSee('Tracciamento acquisto Google')->assertSee('Errore Google')->assertSee('Riprova invio');
        $this->post(route('admin.leads.purchase-conversion.retry', $checkout->lead))->assertRedirect();
        $this->assertSame('pending', $record->fresh()->status);
        Http::assertNothingSent();
        $this->get(route('admin.checkout-orders.show', $checkout))->assertOk()->assertDontSee('Riprova invio');
        $checkout->lead->update(['google_ads_purchase_at' => now()]);
        $this->get(route('admin.checkout-orders.show', $checkout))->assertOk()->assertSee('Segnale inviato il');
    }

    public function test_stripe_completion_succeeds_even_when_the_tracking_table_does_not_exist(): void
    {
        $source = base_path('../public_html/app/Services/CompleteStripeOrderPayment.php');
        if (! is_file($source)) {
            $this->markTestSkipped('Richiede il checkout pubblico nel progetto adiacente.');
        }
        require_once $source;
        Http::fake();
        $checkout = $this->checkout('deposit', 300, 1200);
        $checkout->update(['status' => 'draft', 'paid_at' => null, 'stripe_payment_intent_id' => 'pi_isolated']);
        Schema::drop('lead_purchase_conversions');
        $intent = ['id' => 'pi_isolated', 'status' => 'succeeded', 'amount_received' => 30000,
            'currency' => 'eur', 'metadata' => ['lead_order_checkout_id' => $checkout->id]];

        $handler = new CompleteStripeOrderPayment;
        $this->assertTrue($handler->handle($intent));
        $this->assertTrue($handler->handle($intent));
        $this->assertSame('paid', $checkout->fresh()->status);
        $this->assertNotNull($checkout->fresh()->paid_at);
        $this->assertSame('order_completed', $checkout->lead->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_historical_checkout_with_unknown_date_requires_an_explicit_verified_date(): void
    {
        Http::fake();
        $checkout = $this->checkout();
        $checkout->update(['paid_at' => null]);
        $record = LeadPurchaseConversion::create(['lead_id' => $checkout->lead_id, 'status' => 'review']);
        $this->artisan('crm:sync-purchase-conversions', ['--approve' => $checkout->lead_id])->assertFailed();
        $this->assertSame('review', $record->fresh()->status);
        $date = now()->subDays(5)->startOfSecond();
        $this->artisan('crm:sync-purchase-conversions', ['--approve' => $checkout->lead_id, '--paid-at' => $date->toIso8601String()])->assertSuccessful();
        $this->assertTrue($record->fresh()->occurred_at->eq($date));
        Http::assertNothingSent();
    }

    public function test_successful_google_ads_upload_is_not_repeated_when_ga4_fails(): void
    {
        $checkout = $this->checkout();
        $ga4 = $this->mock(Ga4MeasurementService::class);
        $ga4->shouldReceive('sendPurchase')->once()->ordered()->andThrow(new \RuntimeException('GA4 non disponibile'));
        $ga4->shouldReceive('sendPurchase')->once()->ordered();
        $this->mock(GoogleAdsConversionService::class)->shouldReceive('uploadPurchase')->once()->andReturn([]);
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertNotNull($checkout->lead->fresh()->google_ads_purchase_at);
        $this->assertNull($checkout->lead->fresh()->ga4_purchase_sent_at);
        $this->travel(3)->minutes();
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertSame('sent', LeadPurchaseConversion::sole()->status);
    }

    public function test_legacy_payment_with_a_sales_sheet_but_without_checkout_keeps_tracking_full_order_value(): void
    {
        Http::fake();
        $lead = Lead::create(['uuid' => Str::uuid(), 'status' => 'order_completed', 'payment_amount' => 300]);
        LeadSalesSheet::create(['lead_id' => $lead->id, 'name' => 'Primo ordine', 'revenue_total' => 1000, 'prices_include_vat' => false]);
        app(LeadConversionTrackingService::class)->trackPurchase($lead);
        $this->assertSame('1220.00', LeadPurchaseConversion::sole()->value);
        $this->assertSame('pending', LeadPurchaseConversion::sole()->status);
        Http::assertNothingSent();
    }

    public function test_old_deposit_with_only_the_deposit_value_requires_a_verified_full_order_total(): void
    {
        Http::fake();
        $checkout = $this->checkout('deposit', 300, 300);
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $record = LeadPurchaseConversion::sole();
        $this->assertSame('review', $record->status);
        $this->assertNull($record->value);
        $this->artisan('crm:sync-purchase-conversions', ['--approve' => $checkout->lead_id])->assertFailed();
        $this->artisan('crm:sync-purchase-conversions', ['--approve' => $checkout->lead_id, '--value' => 1200])->assertSuccessful();
        $this->assertSame('1200.00', $record->fresh()->value);
        Http::assertNothingSent();
    }

    public function test_invalid_approval_options_never_fall_through_to_real_uploads(): void
    {
        Http::fake();
        $this->checkout();
        $this->artisan('crm:sync-purchase-conversions', ['--approve' => '0'])->assertFailed();
        $this->artisan('crm:sync-purchase-conversions', ['--value' => '1200'])->assertFailed();
        $this->assertSame(0, LeadPurchaseConversion::count());
        Http::assertNothingSent();
    }

    public function test_retries_obey_backoff_stop_after_eight_failures_and_can_be_restarted_manually(): void
    {
        $this->freezeTime();
        $checkout = $this->checkout();
        $this->mock(Ga4MeasurementService::class)->shouldReceive('sendPurchase')->once();
        $this->mock(GoogleAdsConversionService::class)->shouldReceive('uploadPurchase')->times(9)
            ->andThrow(new \RuntimeException('Google non disponibile'));
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $record = LeadPurchaseConversion::sole();
        $this->assertSame('retry', $record->status);
        $this->assertTrue($record->next_attempt_at->eq(now()->startOfSecond()->addMinutes(2)));
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertSame(1, $record->fresh()->attempts);
        $originalDate = $record->occurred_at;
        for ($attempt = 2; $attempt <= 8; $attempt++) {
            $this->travelTo($record->fresh()->next_attempt_at->addSecond());
            $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
            $this->assertSame($attempt, $record->fresh()->attempts);
        }
        $this->assertSame('failed', $record->fresh()->status);
        $this->assertNull($record->fresh()->next_attempt_at);
        $this->travel(1)->days();
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertSame(8, $record->fresh()->attempts);
        $this->requestManualRetry($checkout->lead);
        $this->assertSame(0, $record->fresh()->attempts);
        $this->artisan('crm:sync-purchase-conversions')->assertSuccessful();
        $this->assertSame(1, $record->fresh()->attempts);
        $this->assertTrue($record->occurred_at->eq($originalDate));
        $this->assertSame('1200.00', $record->value);
        $this->assertSame('paid', $checkout->fresh()->status);
    }

    private function requestManualRetry(Lead $lead): void
    {
        $admin = AdminUser::firstOrCreate(['email' => 'retry@example.test'], [
            'name' => 'Owner', 'password' => 'password', 'role' => 'owner', 'is_active' => true,
        ]);
        $this->actingAs($admin, 'admin')->post(route('admin.leads.purchase-conversion.retry', $lead))->assertRedirect();
    }

    private function checkout(string $type = 'full', float $paid = 1200, float $total = 1200, ?LeadSalesSheet $sheet = null, ?Lead $lead = null): LeadOrderCheckout
    {
        $lead ??= $sheet?->lead ?? Lead::create(['uuid' => Str::uuid(), 'status' => 'new', 'gclid' => 'test-gclid', 'payment_amount' => $paid]);
        $sheet ??= LeadSalesSheet::create(['lead_id' => $lead->id, 'name' => 'Ordine test', 'order_number' => 'ORD-'.Str::random(8)]);

        return LeadOrderCheckout::create(['lead_id' => $lead->id, 'lead_sales_sheet_id' => $sheet->id, 'token' => Str::random(64),
            'proposal_number' => $sheet->order_number, 'order_number' => $sheet->order_number, 'items' => [],
            'payment_type' => $type, 'status' => 'paid', 'paid_at' => now()->subMinute(), 'total_amount' => $paid,
            'order_total_amount' => $total, 'details_completed_at' => now()]);
    }
}
