<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\PlanPayment;
use App\Models\Tenant;
use App\Services\PlanSubscriptionService;
use App\Services\RazorpayClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Company-side "Plan & billing": choose a plan, start a free plan / trial, pay with Razorpay.
 * Every amount is worked out here from the database. The browser only says which plan and which cycle.
 */
class PlanBillingController extends Controller
{
    public function __construct(
        private RazorpayClient $rzp,
        private PlanSubscriptionService $subs,
    ) {}

    private function tenant(): Tenant
    {
        $tenant = Auth::guard('admin')->user()?->tenant;
        abort_unless($tenant, 403, 'No company is linked to this account.');

        return $tenant;
    }

    public function index()
    {
        $tenant = $this->tenant()->load('plan');
        $plan = $tenant->plan;

        $state = match (true) {
            $tenant->status === 'suspended' => 'suspended',
            $tenant->isUsable() && $tenant->status === 'trial' => 'trial',
            $tenant->isUsable() && $plan?->is_free => 'free',
            $tenant->isUsable() => 'active',
            $tenant->isExpired() => 'expired',
            default => 'none',
        };

        return view('pages.billing.plan', [
            'tenant' => $tenant,
            'plan' => $plan,
            'state' => $state,
            'daysLeft' => $tenant->daysLeft(),
            'plans' => Plan::active()->orderBy('sort_order')->get(),
            'modules' => Plan::featureMap(true),
            'payments' => $tenant->payments()->with('plan')->latest()->limit(10)->get(),
            'configured' => $this->rzp->configured(),
            'isTest' => $this->rzp->isTest(),
        ]);
    }

    /** Free plan or one-time free trial. Paid plans are rejected here: they must go through Razorpay. */
    public function start(Request $r, int $plan): JsonResponse
    {
        $tenant = $this->tenant();
        $planModel = Plan::active()->findOrFail($plan);

        $mode = $this->subs->startFreeOrTrial($tenant, $planModel);

        return response()->json([
            'success' => true,
            'message' => $mode === 'trial'
                ? "Your {$planModel->trial_days}-day free trial has started."
                : "You are now on the {$planModel->name} plan.",
        ]);
    }

    /** Step 1 of payment: create the Razorpay order. */
    public function order(Request $r): JsonResponse
    {
        $data = $r->validate([
            'plan_id' => 'required|integer',
            'cycle' => 'required|in:monthly,yearly',
        ]);

        if (! $this->rzp->configured()) {
            return response()->json(['success' => false, 'message' => 'Online payment is not set up yet. Please contact support.'], 503);
        }

        $tenant = $this->tenant();
        $plan = Plan::active()->findOrFail($data['plan_id']);

        if ($plan->is_free) {
            return response()->json(['success' => false, 'message' => 'This plan is free. No payment is needed.'], 422);
        }

        $this->subs->assertCanSwitch($tenant, $plan);

        $rupees = $this->subs->priceFor($plan, $data['cycle']);
        if ($rupees < 1) {
            return response()->json(['success' => false, 'message' => 'This plan has no price set.'], 422);
        }

        $payment = PlanPayment::create([
            'tenant_id' => $tenant->id,
            'plan_id' => $plan->id,
            'billing_cycle' => $data['cycle'],
            'amount' => $rupees * 100,
            'currency' => config('razorpay.currency'),
            'status' => 'created',
        ]);

        try {
            $order = $this->rzp->createOrder($payment->amount, 'plan_' . $payment->id, [
                'tenant_id' => (string) $tenant->id,
                'plan' => $plan->slug,
                'cycle' => $data['cycle'],
            ]);
        } catch (\Throwable $e) {
            Log::error('Razorpay order failed', ['payment' => $payment->id, 'error' => $e->getMessage()]);
            $payment->update(['status' => 'failed', 'failure_reason' => 'order_create_failed']);

            return response()->json(['success' => false, 'message' => 'Could not reach the payment gateway. Please try again.'], 502);
        }

        $payment->update(['razorpay_order_id' => $order['id']]);
        $admin = Auth::guard('admin')->user();

        return response()->json([
            'success' => true,
            'key' => $this->rzp->keyId(),                     // public key id only
            'order_id' => $order['id'],
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'name' => config('app.name'),
            'description' => $plan->name . ' plan (' . $data['cycle'] . ')',
            'prefill' => ['name' => $admin->name, 'email' => $admin->email, 'contact' => $admin->phone],
        ]);
    }

    /** Step 2: the browser reports a finished payment. Nothing is trusted until Razorpay confirms it. */
    public function verify(Request $r): JsonResponse
    {
        $d = $r->validate([
            'razorpay_order_id' => 'required|string|max:40',
            'razorpay_payment_id' => 'required|string|max:40',
            'razorpay_signature' => 'required|string|max:128',
        ]);

        $tenant = $this->tenant();

        // The order must belong to THIS company.
        $payment = PlanPayment::where('razorpay_order_id', $d['razorpay_order_id'])
            ->where('tenant_id', $tenant->id)->first();

        if (! $payment) {
            return response()->json(['success' => false, 'message' => 'Payment not found.'], 404);
        }

        if ($payment->status === 'paid') {
            return response()->json(['success' => true, 'message' => 'Payment already confirmed.']);
        }

        if (! $this->rzp->verifyPaymentSignature($d['razorpay_order_id'], $d['razorpay_payment_id'], $d['razorpay_signature'])) {
            Log::warning('Razorpay bad signature', ['payment' => $payment->id, 'tenant' => $tenant->id]);

            return response()->json(['success' => false, 'message' => 'Payment could not be verified.'], 422);
        }

        // A payment id can only ever settle one order.
        if (PlanPayment::where('razorpay_payment_id', $d['razorpay_payment_id'])->where('id', '!=', $payment->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'Payment could not be verified.'], 422);
        }

        try {
            $remote = $this->rzp->fetchPayment($d['razorpay_payment_id']);

            $matches = ($remote['order_id'] ?? null) === $payment->razorpay_order_id
                && (int) ($remote['amount'] ?? 0) === (int) $payment->amount
                && ($remote['currency'] ?? null) === $payment->currency;

            if (! $matches) {
                Log::warning('Razorpay payment mismatch', ['payment' => $payment->id]);

                return response()->json(['success' => false, 'message' => 'Payment details do not match.'], 422);
            }

            if (($remote['status'] ?? '') === 'authorized') {
                $remote = $this->rzp->capture($d['razorpay_payment_id'], (int) $payment->amount);
            }

            if (($remote['status'] ?? '') !== 'captured') {
                return response()->json(['success' => false, 'message' => 'Payment is not completed yet.'], 422);
            }
        } catch (\Throwable $e) {
            Log::error('Razorpay verify failed', ['payment' => $payment->id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Could not confirm the payment. If money was deducted it will be applied automatically.'], 502);
        }

        $this->subs->activatePaid($payment, $d['razorpay_payment_id']);

        return response()->json(['success' => true, 'message' => 'Payment received. Your plan is active.']);
    }

    /** Browser tells us the checkout failed. Only a not-yet-paid order of this company can be marked. */
    public function failed(Request $r): JsonResponse
    {
        $d = $r->validate([
            'razorpay_order_id' => 'required|string|max:40',
            'reason' => 'nullable|string|max:190',
        ]);

        PlanPayment::where('razorpay_order_id', $d['razorpay_order_id'])
            ->where('tenant_id', $this->tenant()->id)
            ->where('status', 'created')
            ->update(['status' => 'failed', 'failure_reason' => $d['reason'] ?? 'payment_failed']);

        return response()->json(['success' => true]);
    }

    /** Razorpay -> server. No login and no CSRF: the signature is the proof. */
    public function webhook(Request $r)
    {
        if (! $this->rzp->verifyWebhookSignature($r->getContent(), (string) $r->header('X-Razorpay-Signature'))) {
            return response('Invalid signature', 400);
        }

        $event = $r->json('event');
        $entity = $r->json('payload.payment.entity') ?? [];
        $payment = ! empty($entity['order_id'])
            ? PlanPayment::where('razorpay_order_id', $entity['order_id'])->first()
            : null;

        if (! $payment) {
            return response('ok');
        }

        if (in_array($event, ['payment.captured', 'order.paid'], true)
            && (int) ($entity['amount'] ?? 0) === (int) $payment->amount
            && ($entity['currency'] ?? null) === $payment->currency
            && ! empty($entity['id'])
            && ! PlanPayment::where('razorpay_payment_id', $entity['id'])->where('id', '!=', $payment->id)->exists()) {
            $this->subs->activatePaid($payment, $entity['id']);
        } elseif ($event === 'payment.failed' && $payment->status === 'created') {
            $payment->update(['status' => 'failed', 'failure_reason' => substr((string) ($entity['error_description'] ?? 'payment_failed'), 0, 190)]);
        }

        return response('ok');
    }
}