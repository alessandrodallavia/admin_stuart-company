<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_purchase_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('checkout_id')->nullable()->constrained('lead_order_checkouts')->nullOnDelete();
            $table->decimal('value', 12, 2)->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->timestamp('occurred_at')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        // Existing payments are held for review, never uploaded by the scheduler.
        DB::table('leads')->where(function ($query) {
            $query->where('status', 'order_completed')->orWhereExists(function ($paid) {
                $paid->selectRaw('1')->from('lead_order_checkouts')
                    ->whereColumn('lead_order_checkouts.lead_id', 'leads.id')->where('status', 'paid');
            });
        })->where('is_training', false)->select('id')->orderBy('id')->chunkById(200, function ($leads) {
            DB::table('lead_purchase_conversions')->insert($leads->map(fn ($lead) => [
                'lead_id' => $lead->id, 'status' => 'review',
                'created_at' => now(), 'updated_at' => now(),
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_purchase_conversions');
    }
};
