<?php

namespace App\Http\Controllers\Console;

use App\Http\Controllers\Console\Concerns\ManagesTenants;
use App\Http\Controllers\Controller;
use App\Models\{Admin, Branch, CompanyConsole, Plan, PlanPayment, Tenant};
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\{Auth, DB, Hash, Log, Password, Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Console > Companies (modal UI).
 * A "company" is now a Tenant (+ its CompanyConsole workspace + first Admin login).
 * Routes and JSON responses are unchanged, so the existing views and company-modal.js keep working.
 * Company profile fields (contact, mobile, email, city, state, GST, address) live in company_consoles.settings['profile'].
 */
class CompanyController extends Controller
{
    use ManagesTenants;

    public const STATES = ['Rajasthan', 'Delhi', 'Maharashtra', 'Gujarat', 'Karnataka', 'Uttar Pradesh', 'West Bengal', 'Tamil Nadu', 'Telangana', 'Madhya Pradesh', 'Punjab', 'Haryana', 'Bihar', 'Kerala'];

    private const PROFILE = ['contact_name', 'mobile', 'email', 'city', 'state', 'gst_number', 'address'];

    /** Profile field => company_consoles column names it may live in (first one that exists is used). */
    private const COLUMNS = [
        'contact_name' => ['contact_name', 'owner_name'], 'mobile' => ['mobile', 'phone'], 'email' => ['email'],
        'city' => ['city'], 'state' => ['state'], 'gst_number' => ['gst_number', 'gst'], 'address' => ['address'],
    ];

    /* ================================================================ CREATE */

    public function create()
    {
        $plans = Plan::active()->orderBy('sort_order')->get();
        return view('superadminconsole.pages.console.companies.create', ['plans' => $plans, 'states' => self::STATES, 'selected' => ($plans->firstWhere('is_popular', true) ?? $plans->first())?->slug]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120',
            'contact_name' => 'required|string|max:100',
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'email' => 'required|email:strict|max:150',
            'city' => 'required|string|max:80',
            'state' => 'required|string|max:80',
            'gst_number' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/i'],
            'address' => 'nullable|string|max:300',
            'plan' => ['required', Rule::exists('plans', 'slug')->where('is_active', true)],
            'admin_name' => 'required|string|max:100',
            'admin_email' => 'required|email:strict|max:150|unique:admins,email',   // globally unique: login depends on it
            'admin_password' => 'required|string|min:10|max:100',
        ], ['mobile.regex' => 'Enter a valid 10-digit Indian mobile number.', 'gst_number.regex' => 'Enter a valid 15-character GSTIN.']);

        $plan = Plan::where('slug', $d['plan'])->firstOrFail();

        // Straight from the Plan model: a free plan is active at once; a paid plan waits (pending) until it is paid/activated.
        $state  = $plan->startingState();
        $access = $plan->is_free ? "{$plan->name} (free plan)" : "{$plan->name} · pending payment";

        $profile = Arr::only($d, self::PROFILE);
        $profile['gst_number'] = strtoupper($profile['gst_number'] ?? '') ?: null;

        [$tenant, $console] = DB::transaction(function () use ($d, $plan, $state, $profile) {
            $tenant  = Tenant::create(['name' => $d['name'], 'plan_id' => $plan->id] + $state);
            $console = CompanyConsole::create($this->consoleData($tenant, $profile, true));

            // First login of the company: a company super admin, so they can invite the team and finish onboarding.
            (new Admin)->forceFill([
                'name' => $d['admin_name'], 'email' => strtolower(trim($d['admin_email'])), 'phone' => $d['mobile'],
                'password' => Hash::make($d['admin_password']), 'role' => 'super_admin', 'status' => 'active',
                'tenant_id' => $tenant->id,
            ])->save();

            return [$tenant, $console];
        });

        $this->log($tenant, 'created', "Company created on the {$plan->name} plan" . ($plan->is_free ? '' : ' (pending payment)'));

        try {   // nice-to-have: never block company creation (skipped while there is no Branch model)
            if (class_exists(Branch::class)) Branch::create(['company_console_id' => $console->id, 'name' => 'Head Office', 'city' => $d['city'], 'is_head_office' => true]);
        } catch (\Throwable $e) {
            Log::warning('Head office branch not created', ['tenant' => $tenant->id, 'error' => $e->getMessage()]);
        }

        return response()->json([
            'company' => ['name' => $tenant->name, 'access' => $access],
            'email' => strtolower(trim($d['admin_email'])), 'login_url' => route('login'),
        ], 201);
    }

    /* ================================================================= LIST */

    public function index(Request $r)
    {
        $q = Tenant::with(['plan', 'companyConsole'])->withCount('admins')->latest('id');

        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%$s%")
                ->orWhereHas('admins', fn ($a) => $a->where('email', 'like', "%$s%")->orWhere('name', 'like', "%$s%"))
                ->orWhereHas('companyConsole', fn ($c) => $c->where('settings', 'like', "%$s%")));
        }
        if ($r->filled('status')) $this->filterStatus($q, (string) $r->query('status'));
        if ($r->filled('plan')) $q->whereHas('plan', fn ($p) => $p->where('slug', $r->query('plan')));

        $companies = $q->paginate(10)->withQueryString();
        $this->decorate($companies->getCollection());

        $count = fn (string $s) => tap(Tenant::query(), fn ($b) => $this->filterStatus($b, $s))->count();

        return view('superadminconsole.pages.console.companies.index', [
            'companies' => $companies, 'plans' => Plan::orderBy('sort_order')->get(),
            'stats' => ['total' => Tenant::count(), 'active' => $count('active'), 'trial' => $count('trial'), 'suspended' => $count('suspended')],
        ]);
    }

    /* ================================================================ DETAIL */

    /** HTML fragment for the company details modal (overview / edit / upgrade tabs). */
    public function show(Tenant $company)
    {
        $company->load(['plan', 'companyConsole']);
        $planId = $company->plan_id;

        $users = $company->admins()->orderByRaw("role = 'super_admin' desc")->orderBy('id')->get(['id', 'name', 'email', 'role']);
        $invoices = $this->linked($company->invoices()) ? $company->invoices()->latest('id')->limit(10)->get() : collect();
        $activities = $this->linked($company->activities())
            ? $company->activities()->with('admin:id,name')->latest('id')->limit(30)->get() : collect();
        $plans = Plan::where('is_active', true)->orWhere('id', $planId)->orderBy('sort_order')->get();

        $this->decorate(collect([$company]));   // last: after this the model carries display-only attributes
        $company->setAttribute('users_count', $users->count());

        return view('superadminconsole.pages.console.companies._detail', [
            'c' => $company, 'plans' => $plans, 'states' => self::STATES, 'modules' => Plan::featureMap(true),
            'activities' => $activities, 'invoices' => $invoices, 'users' => $users,
        ]);
    }

    /* ================================================================== EDIT */

    public function update(Request $r, Tenant $company)
    {
        $d = $r->validate([
            'name' => 'required|string|max:120', 'contact_name' => 'required|string|max:100',
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'email' => 'required|email:strict|max:150',
            'city' => 'required|string|max:80', 'state' => 'required|string|max:80',
            'gst_number' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/i'], 'address' => 'nullable|string|max:300',
        ], ['mobile.regex' => 'Enter a valid 10-digit Indian mobile number.', 'gst_number.regex' => 'Enter a valid 15-character GSTIN.']);

        $profile = Arr::only($d, self::PROFILE);
        $profile['gst_number'] = strtoupper($profile['gst_number'] ?? '') ?: null;

        DB::transaction(function () use ($company, $d, $profile) {
            $company->update(['name' => $d['name']]);
            $data = $this->consoleData($company, $profile);
            $console = $company->companyConsole;
            $console ? $console->update(Arr::except($data, ['tenant_id'])) : CompanyConsole::create($this->consoleData($company, $profile, true));
        });

        $this->log($company, 'updated', 'Company details edited');
        return response()->json(['message' => 'Company details updated.']);
    }

    /* =============================================================== UPGRADE */

    /** Trial -> paid, or change plan / billing cycle. Records a payment whenever money is due. */
    public function upgrade(Request $r, Tenant $company)
    {
        $d = $r->validate([
            'plan' => ['required', Rule::exists('plans', 'slug')->where('is_active', true)],
            'billing_cycle' => 'required|in:monthly,yearly',
        ]);
        $plan = Plan::where('slug', $d['plan'])->firstOrFail();

        $users = $company->seatsUsed();
        if ($plan->max_users !== null && $users > $plan->max_users) {
            throw ValidationException::withMessages(['plan' => "{$company->name} has {$users} users but {$plan->name} allows only {$plan->max_users}. Remove users first or pick a bigger plan."]);
        }
        $branches = $company->branchesUsed();
        if ($plan->max_branches !== null && $branches > $plan->max_branches) {
            throw ValidationException::withMessages(['plan' => "{$company->name} has {$branches} branches but {$plan->name} allows only {$plan->max_branches}."]);
        }

        $company->loadMissing('plan');
        $old = $company->plan; $oldEnd = $company->subscription_ends_at; $from = $company->status;
        $cycle = $d['billing_cycle']; $yearly = $cycle === 'yearly';
        $lastCycle  = $company->payments()->where('status', 'paid')->latest('id')->value('billing_cycle');
        $activating = $company->status !== 'active';

        if (!$activating && $old && $old->id === $plan->id && ($plan->is_free || $lastCycle === $cycle)) {
            return response()->json(['message' => 'No changes to apply.']);
        }

        // Free plan: no dates, no payment.
        if ($plan->is_free) {
            $company->update(['plan_id' => $plan->id, 'status' => 'active', 'trial_ends_at' => null, 'subscription_ends_at' => null]);
            $this->log($company, 'upgraded', "Plan changed from " . ($old->name ?? '—') . " to {$plan->name}");
            return response()->json(['message' => "Plan changed to {$plan->name}."]);
        }

        $restart = $activating || $lastCycle !== $cycle || !$oldEnd;
        $ends = $restart ? ($yearly ? now()->addYear() : now()->addMonth()) : $oldEnd;

        $msg = null; $due = 0;
        DB::transaction(function () use ($company, $plan, $cycle, $old, $oldEnd, $from, $activating, $restart, $ends, $yearly, &$msg, &$due) {
            $company->update(['plan_id' => $plan->id, 'status' => 'active', 'trial_ends_at' => null, 'subscription_ends_at' => $ends]);
            if ($restart) {
                $due = $this->priceFor($plan, $cycle);
                $msg = $activating ? "Upgraded from {$from} to {$plan->name} ({$cycle})" : "Billing cycle changed to {$cycle} on {$plan->name}";
            } else { // mid-cycle plan change: bill only the prorated price difference
                $span = $yearly ? 365 : 30;
                $left = min(max(0, (int) now()->diffInDays($oldEnd, false)), $span);
                $due  = (int) round(max(0, $this->priceFor($plan, $cycle) - ($old ? $this->priceFor($old, $cycle) : 0)) * $left / $span);
                $msg  = 'Plan changed from ' . ($old->name ?? '—') . " to {$plan->name}";
            }
            if ($due > 0) $this->recordPayment($company, $plan, $cycle, $due, $ends);
        });

        $this->log($company, 'upgraded', $msg . ($due > 0 ? ", ₹" . number_format($due) . " payment recorded" : ''));
        return response()->json(['message' => $activating ? "{$company->name} is now on the {$plan->name} plan." : "Plan changed to {$plan->name}."]);
    }

    /* ================================================== EXTEND / STATUS / DELETE */

    public function extendTrial(Request $r, Tenant $company)
    {
        $days = (int) $r->validate(['days' => 'required|integer|min:1|max:90'])['days'];
        if ($err = $this->doExtend($company, $days)) throw ValidationException::withMessages(['days' => $err]);
        return response()->json(['message' => "Extended by {$days} days."]);
    }

    public function setStatus(Request $r, Tenant $company)
    {
        $action = $r->validate(['action' => 'required|in:suspend,reactivate'])['action'];
        $err = $action === 'suspend' ? $this->doSuspend($company) : $this->doReactivate($company);
        if ($err) throw ValidationException::withMessages(['action' => $err]);
        return response()->json(['message' => $action === 'suspend' ? 'Company suspended.' : 'Company reactivated.']);
    }

    public function destroy(Request $r, Tenant $company)
    {
        $r->validate(['confirm_name' => ['required', Rule::in([$company->name])]], ['confirm_name.in' => 'The name you typed does not match.']);
        if ($err = $this->doDelete($company)) throw ValidationException::withMessages(['confirm_name' => $err]);
        return response()->json(['message' => 'Company deleted.']);
    }

    /* ============================================================== PASSWORDS */

    /** Emails the user a standard "choose a new password" link. */
    public function sendResetLink(Request $r, Tenant $company)
    {
        $user = $company->admins()->findOrFail($r->validate(['user_id' => 'required|integer'])['user_id']);
        $broker = config('auth.passwords.admins') ? 'admins' : null;
        $status = Password::broker($broker)->sendResetLink(['email' => $user->email]);
        if ($status !== Password::RESET_LINK_SENT) throw ValidationException::withMessages(['user_id' => __($status)]);
        $this->log($company, 'password', "Password reset link emailed to {$user->email}");
        return response()->json(['message' => "Reset link sent to {$user->email}."]);
    }

    public function resetPassword(Request $r, Tenant $company)
    {
        $d = $r->validate(['user_id' => 'required|integer', 'password' => 'required|string|min:10|max:100']);
        $user = $company->admins()->findOrFail($d['user_id']);
        $user->forceFill(['password' => Hash::make($d['password']), 'remember_token' => Str::random(60)])->save();
        if (config('session.driver') === 'database') DB::table('sessions')->where('user_id', $user->id)->delete(); // sign them out everywhere
        $this->log($company, 'password', "Password changed for {$user->email}");
        return response()->json(['message' => "Password changed for {$user->name}."]);
    }

    /* ================================================================ HELPERS */

    /** company_consoles row for a tenant: fills only the columns that really exist in your table. */
    private function consoleData(Tenant $t, array $profile, bool $creating = false): array
    {
        $cols = Schema::getColumnListing('company_consoles');
        $data = ['tenant_id' => $t->id];

        if ($creating) {   // set once, never rewritten on edit
            if (in_array('slug', $cols, true)) $data['slug'] = (Str::slug($t->name) ?: 'company') . '-' . Str::lower(Str::random(4));
            if (in_array('created_by', $cols, true)) $data['created_by'] = Auth::guard('superadmin')->id();
        }

        if (in_array('name', $cols, true)) $data['name'] = $t->name;
        foreach (self::COLUMNS as $key => $names) {
            foreach ($names as $n) {
                if (in_array($n, $cols, true)) { $data[$n] = $profile[$key] ?? null; break; }
            }
        }
        if (in_array('settings', $cols, true)) $data['settings'] = ['profile' => $profile];

        return $data;
    }

    /** Reads the company profile back: real columns first, then settings['profile']. */
    private function profileOf(?CompanyConsole $c): array
    {
        if (!$c) return [];
        $raw = $c->getAttributes();
        $settings = $raw['settings'] ?? null;
        $settings = is_string($settings) ? (json_decode($settings, true) ?: []) : (is_array($settings) ? $settings : []);

        $out = [];
        foreach (self::COLUMNS as $key => $names) {
            $out[$key] = null;
            foreach ($names as $n) {
                if (isset($raw[$n]) && $raw[$n] !== '') { $out[$key] = $raw[$n]; break; }
            }
            $out[$key] ??= $settings['profile'][$key] ?? null;
        }
        return $out;
    }

    private function priceFor(Plan $p, string $cycle): int
    {
        return (int) ($cycle === 'yearly' ? $p->yearly_price : $p->monthly_price);
    }

    /** A payment taken outside Razorpay (set up from the console). Amount is stored in paise like the Razorpay flow. */
    private function recordPayment(Tenant $t, Plan $plan, string $cycle, int $rupees, $periodEnds): void
    {
        if ($rupees < 1) return;
        PlanPayment::create([
            'tenant_id' => $t->id, 'plan_id' => $plan->id, 'billing_cycle' => $cycle,
            'amount' => $rupees * 100, 'currency' => config('razorpay.currency', 'INR'),
            'status' => 'paid', 'paid_at' => now(), 'period_ends_at' => $periodEnds,
        ]);
    }

    /**
     * Give each Tenant the attributes the existing Company views read (contact, city, planDetail, max_users...).
     * Display only: never save a model after this has run.
     */
    private function decorate($tenants): void
    {
        $tenants = collect($tenants);
        $cycles = PlanPayment::where('status', 'paid')->whereIn('tenant_id', $tenants->pluck('id'))
            ->latest('id')->get()->unique('tenant_id')->pluck('billing_cycle', 'tenant_id');

        foreach ($tenants as $t) {
            $plan    = $t->plan;                                   // read the relation BEFORE 'plan' becomes a slug attribute
            $profile = $this->profileOf($t->companyConsole);
            $users   = $t->admins_count ?? null;
            $status  = $this->displayStatus($t);

            $t->setRelation('planDetail', $plan);
            foreach (self::PROFILE as $k) $t->setAttribute($k, $profile[$k] ?? null);
            $t->setAttribute('plan', $plan?->slug);
            $t->setAttribute('status', $status);
            $t->setAttribute('billing_cycle', $cycles[$t->id] ?? null);
            $t->setAttribute('max_users', $plan?->max_users);
            $t->setAttribute('max_branches', $plan?->max_branches);
            if ($users !== null) $t->setAttribute('users_count', $users);
        }
    }
}