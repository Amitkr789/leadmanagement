<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlanSubscriptionService
{
    /** Price in rupees for a cycle. Always read from the database, never from the browser. */
    public function priceFor(Plan $plan, string $cycle): int
    {
        return (int) ($cycle === 'yearly' ? $plan->yearly_price : $plan->monthly_price);
    }

    /** Blocks plans that are off, accounts that are suspended and downgrades that would not fit. */
    public function assertCanSwitch(Tenant $tenant, Plan $plan): void
    {
        if (! $plan->is_active) {
            $this->fail('This plan is not available right now.');
        }

        if ($tenant->status === 'suspended') {
            $this->fail('Your account is suspended. Please contact support.');
        }

        if ($tenant->seatsUsed() > $plan->max_users) {
            $this->fail("This plan allows {$plan->max_users} users but you have {$tenant->seatsUsed()}. Remove some users first.");
        }

        if ($tenant->branchesUsed() > $plan->max_branches) {
            $this->fail("This plan allows {$plan->max_branches} branches but you have {$tenant->branchesUsed()}. Remove some branches first.");
        }
    }

    /** Free plan or one-time free trial. No payment involved. */
    public function startFreeOrTrial(Tenant $tenant, Plan $plan): string
    {
        $this->assertCanSwitch($tenant, $plan);

        if ($tenant->canStartFree($plan)) {
            $mode = 'free';
        } elseif ($tenant->canStartTrial($plan)) {
            $mode = 'trial';
        } else {
            $this->fail($plan->is_free
                ? 'You have a paid plan running. The free plan can be chosen after it ends.'
                : 'A free trial is not available for this plan. Please pay to continue.');
        }

        $tenant->forceFill(['plan_id' => $plan->id, 'billing_cycle' => 'monthly'] + $plan->startingState())->save();

        return $mode;
    }

    /** Marks a payment paid and switches the plan on. Safe to call twice (verify + webhook). */
    public function activatePaid(PlanPayment $payment, string $razorpayPaymentId): PlanPayment
    {
        return DB::transaction(function () use ($payment, $razorpayPaymentId) {
            $pay = PlanPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($pay->status === 'paid') {
                return $pay;
            }

            $tenant = Tenant::whereKey($pay->tenant_id)->lockForUpdate()->firstOrFail();
            $plan = Plan::findOrFail($pay->plan_id);

            // Renewing the same plan before it ends adds time on top, otherwise the new period starts now.
            $renewing = (bool) ($tenant->plan_id === $plan->id
                && $tenant->status === 'active'
                && $tenant->subscription_ends_at?->isFuture());

            $start = $renewing ? $tenant->subscription_ends_at->copy() : now();
            $end = $pay->billing_cycle === 'yearly' ? $start->copy()->addYear() : $start->copy()->addMonth();

            $tenant->forceFill([
                'plan_id' => $plan->id,
                'status' => 'active',
                'billing_cycle' => $pay->billing_cycle,
                'subscription_ends_at' => $end,
            ])->save();

            $pay->forceFill([
                'status' => 'paid',
                'razorpay_payment_id' => $razorpayPaymentId,
                'failure_reason' => null,
                'paid_at' => now(),
                'period_ends_at' => $end,
            ])->save();

            // Hook: create the owner-console Invoice row here once its columns are known.

            return $pay;
        });
    }

    private function fail(string $message): void
    {
        throw ValidationException::withMessages(['plan' => $message]);
    }
}