<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->index();
            $t->unsignedBigInteger('plan_id')->index();
            $t->string('billing_cycle', 10);                     // monthly | yearly
            $t->unsignedBigInteger('amount');                    // in paise, always worked out on the server
            $t->string('currency', 3)->default('INR');
            $t->string('razorpay_order_id', 40)->nullable()->unique();
            $t->string('razorpay_payment_id', 40)->nullable()->unique();
            $t->string('status', 12)->default('created')->index(); // created | paid | failed
            $t->string('failure_reason', 190)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('period_ends_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_payments');
    }
};