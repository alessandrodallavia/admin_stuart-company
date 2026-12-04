<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Services\GoogleAdsConversionService;
use Google\Ads\GoogleAds\V24\Services\ClickConversionResult;
use Google\Ads\GoogleAds\V24\Services\UploadClickConversionsRequest;
use Google\Ads\GoogleAds\V24\Services\UploadClickConversionsResponse;
use Tests\TestCase;

class GoogleAdsPurchasePayloadTest extends TestCase
{
    public function test_purchase_upload_uses_full_value_original_payment_time_and_stable_order_id(): void
    {
        config(['services.google_ads.developer_token' => 'test', 'services.google_ads.client_id' => 'test',
            'services.google_ads.client_secret' => 'test', 'services.google_ads.refresh_token' => 'test',
            'services.google_ads.customer_id' => '123-456-7890', 'services.google_ads.purchase_conversion_action_id' => '321']);
        $date = now()->subDays(4)->startOfSecond();
        $uploader = \Mockery::mock();
        $uploader->shouldReceive('uploadClickConversions')->once()->withArgs(function (UploadClickConversionsRequest $request, array $options) use ($date) {
            $conversion = $request->getConversions()[0];

            return $conversion->getConversionValue() === 1200.0
                && $conversion->getConversionDateTime() === $date->format('Y-m-d H:i:sP')
                && $conversion->getOrderId() === 'purchase-stable-lead'
                && $conversion->getGclid() === 'test-click'
                && $conversion->getConversionAction() === 'customers/1234567890/conversionActions/321'
                && $options['timeoutMillis'] === 15000;
        })->andReturn(new UploadClickConversionsResponse(['results' => [new ClickConversionResult]]));
        $client = \Mockery::mock();
        $client->shouldReceive('getConversionUploadServiceClient')->once()->andReturn($uploader);
        $service = new class($client) extends GoogleAdsConversionService
        {
            public function __construct(private $fakeClient) {}

            protected function client()
            {
                return $this->fakeClient;
            }
        };
        $lead = new Lead(['uuid' => 'stable-lead', 'gclid' => 'test-click', 'payment_amount' => 300, 'quote_amount' => 999]);
        $this->assertSame(1, $service->uploadPurchase($lead, $date, 1200)['results_count']);
    }
}
