<?php

namespace App\Http\Controllers\Console;

use App\Http\Controllers\Console\Concerns\ManagesTenants;
use App\Http\Controllers\Controller;
use App\Models\{Admin, CompanyActivity, Plan, PlanPayment, Tenant};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Log, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Tenants & Subscriptions (super-admin console).
 * Every action is a normal form POST + redirect with a flash message: no fetch/JSON, so nothing fails silently.
 */
class TenantController extends Controller
{
    use ManagesTenants;

    private const STATUSES = ['trial', 'active', 'expired', 'suspended', 'pending'];

    /* ================================================================ LIST */

    public function index(Request $r)
    {
        $q = Tenant::query()->with(['plan', 'companyConsole'])->withCount('admins')->latest('id');

        $planFilter = (string) $r->query('plan', '');
        if ($planFilter === 'none') {
            $q->whereNull('plan_id');
        } else {
            $q->whereNotNull('plan_id');
            if (ctype_digit($planFilter)) $q->where('plan_id', (int) $planFilter);
        }

        $status = (string) $r->query('status', '');
        if ($status !== '') $this->filterStatus($q, $status);

        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhereHas('admins', fn ($a) => $a->where('email', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%")));
        }

        $tenants = $q->paginate(10)->withQueryString();
        $tenants->getCollection()->each(fn (Tenant $t) => $t->setAttribute('display_status', $this->displayStatus($t)));
        $ids = $tenants->pluck('id');

        $owners  = Admin::whereIn('tenant_id', $ids)->orderBy('id')->get(['id', 'tenant_id', 'name', 'email'])->unique('tenant_id')->keyBy('tenant_id');
        $lastPay = PlanPayment::whereIn('tenant_id', $ids)->latest('id')->get()->unique('tenant_id')->keyBy('tenant_id');

        $base  = Tenant::query()->whereNotNull('plan_id');
        $count = fn (string $s) => tap(clone $base, fn ($b) => $this->filterStatus($b, $s))->count();

        return view('superadminconsole.pages.console.tenants.index', [
            'tenants' => $tenants, 'owners' => $owners, 'lastPay' => $lastPay,
            'plans'   => Plan::orderBy('sort_order')->get(['id', 'name']),
            'filters' => ['q' => (string) $r->query('q'), 'status' => $status, 'plan' => $planFilter],
            'stats'   => [
                'total'     => (clone $base)->count(),
                'active'    => $count('active'),
                'trial'     => $count('trial'),
                'expiring'  => $count('expiring'),
                'attention' => $count('expired') + $count('suspended'),
                'revenue'   => intdiv((int) PlanPayment::where('status', 'paid')->sum('amount'), 100),
            ],
        ]);
    }

    /* ============================================================== DETAIL */

    public function show(Tenant $tenant)
    {
        $tenant->load(['plan', 'companyConsole']);

        $payments = $tenant->payments()->with('plan:id,name')->latest('id')->get();
        $paid     = $payments->where('status', 'paid');

        return view('superadminconsole.pages.console.tenants.show', [
            'tenant'  => $tenant,
            'status'  => $this->displayStatus($tenant),
            'plans'   => Plan::orderBy('sort_order')->get(['id', 'name', 'is_free']),
            'modules' => Plan::featureMap(true),
            'payments' => $payments,
            'summary' => [
                'paid_total' => intdiv((int) $paid->sum('amount'), 100),
                'paid'       => $paid->count(),
                'pending'    => $payments->where('status', 'created')->count(),
                'failed'     => $payments->where('status', 'failed')->count(),
                'last'       => $payments->first(),
                'lastPaid'   => $paid->first(),
            ],
            'team'       => $tenant->admins()->orderBy('id')->get(['id', 'name', 'email']),
            'activities' => $this->linked($tenant->activities())
                ? $tenant->activities()->with('admin:id,name')->latest('id')->limit(25)->get()
                : collect(),
        ]);
    }

    /* =============================================================== EDIT */

    public function update(Request $r, Tenant $tenant)
    {
        $d = $r->validate([
            'name'                 => 'required|string|max:120',
            'plan_id'              => ['required', Rule::exists('plans', 'id')],
            'status'               => ['required', Rule::in(self::STATUSES)],
            'trial_ends_at'        => 'nullable|date',
            'subscription_ends_at' => 'nullable|date',
        ]);

        $plan = Plan::findOrFail($d['plan_id']);

        if ($d['status'] === 'trial' && empty($d['trial_ends_at'])) {
            throw ValidationException::withMessages(['trial_ends_at' => 'Pick the trial end date for a trial tenant.']);
        }
        if ($d['status'] === 'active' && !$plan->is_free && empty($d['subscription_ends_at'])) {
            throw ValidationException::withMessages(['subscription_ends_at' => 'Pick the subscription end date for an active paid tenant.']);
        }
        if ($plan->max_users !== null && $tenant->seatsUsed() > $plan->max_users) {
            throw ValidationException::withMessages(['plan_id' => "{$tenant->name} has {$tenant->seatsUsed()} users but {$plan->name} allows only {$plan->max_users}."]);
        }
        if ($plan->max_branches !== null && $tenant->branchesUsed() > $plan->max_branches) {
            throw ValidationException::withMessages(['plan_id' => "{$tenant->name} has {$tenant->branchesUsed()} branches but {$plan->name} allows only {$plan->max_branches}."]);
        }

        foreach (['trial_ends_at', 'subscription_ends_at'] as $k) {
            $d[$k] = filled($d[$k] ?? null) ? Carbon::parse($d[$k])->endOfDay() : null;
        }

        $tenant->fill($d);
        $changed = array_keys($tenant->getDirty());
        if (!$changed) return back()->with('success', 'No changes to save.');

        $tenant->save();
        $this->log($tenant, 'updated', 'Tenant edited by super admin (' . implode(', ', $changed) . ')');

        return redirect()->route('console.tenants.show', $tenant)->with('success', 'Tenant updated.');
    }

    /* ===================================================== SINGLE ACTIONS */

    public function extend(Request $r, Tenant $tenant)
    {
        $days = (int) $r->validate(['days' => 'required|integer|min:1|max:365'])['days'];
        $err  = $this->doExtend($tenant, $days);

        return $err ? back()->with('error', $err) : back()->with('success', "{$tenant->name}: extended by {$days} days.");
    }

    public function setStatus(Request $r, Tenant $tenant)
    {
        $action = $r->validate(['action' => 'required|in:suspend,reactivate'])['action'];
        $err = $action === 'suspend' ? $this->doSuspend($tenant) : $this->doReactivate($tenant);

        return $err ? back()->with('error', $err)
                    : back()->with('success', $action === 'suspend' ? "{$tenant->name} suspended." : "{$tenant->name} reactivated.");
    }

    public function destroy(Request $r, Tenant $tenant)
    {
        $typed = trim((string) $r->input('confirm'));
        if (!in_array($typed, [$tenant->name, 'DELETE'], true)) {
            return back()->with('error', 'The confirmation text did not match. Nothing was deleted.');
        }

        $name = $tenant->name;
        $err  = $this->doDelete($tenant);

        return $err ? back()->with('error', "{$name}: {$err}")
                    : redirect()->route('console.tenants.index')->with('success', "{$name} deleted.");
    }

    /* ============================================================== BULK */

    public function bulk(Request $r)
    {
        $d = $r->validate([
            'action'    => 'required|in:suspend,reactivate,extend,delete',
            'ids'       => 'required|array|min:1|max:200',
            'ids.*'     => 'integer',
            'bulk_days' => 'required_if:action,extend|nullable|integer|min:1|max:365',
        ], ['ids.required' => 'Select at least one tenant first.', 'ids.min' => 'Select at least one tenant first.']);

        if ($d['action'] === 'delete' && trim((string) $r->input('confirm')) !== 'DELETE') {
            return back()->with('error', 'Type DELETE to confirm. Nothing was deleted.');
        }

        $done = 0; $skipped = [];
        foreach (Tenant::with('plan')->whereIn('id', $d['ids'])->get() as $t) {
            $name = $t->name;
            $err = match ($d['action']) {
                'suspend'    => $this->doSuspend($t),
                'reactivate' => $this->doReactivate($t),
                'extend'     => $this->doExtend($t, (int) $d['bulk_days']),
                'delete'     => $this->doDelete($t),
            };
            $err ? $skipped[] = "{$name}: {$err}" : $done++;
        }

        $past = ['suspend' => 'suspended', 'reactivate' => 'reactivated', 'extend' => "extended by {$r->input('bulk_days')} days", 'delete' => 'deleted'][$d['action']];
        $flash = back();
        if ($done) $flash->with('success', "{$done} tenant(s) {$past}.");
        if ($skipped) $flash->with('warning_list', $skipped);

        return $flash;
    }
}