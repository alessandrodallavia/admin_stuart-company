<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('whatsapp:sync-follow-ups')->everyFiveMinutes();
Schedule::command('email:sync')->everyMinute()->withoutOverlapping();
Schedule::command('email:send-lead-welcomes')->everyMinute()->withoutOverlapping();
Schedule::command('crm:sync-google-ads --days=30')
    ->hourly()
    ->when(fn () => app()->environment('production'))
    ->withoutOverlapping();

Schedule::command('email:send-ecommerce-confirmations')->everyMinute()->withoutOverlapping();

Schedule::command('email:send-ecommerce-updates')->everyMinute()->withoutOverlapping();
Schedule::command('orders:sync-ecommerce-payments')->everyMinute()->withoutOverlapping();

Schedule::command('crm:sync-purchase-conversions')->everyMinute()->withoutOverlapping(20);
