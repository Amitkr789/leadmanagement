<?php

namespace App\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Models\{Admin, PlanPayment, Tenant};
use Illuminate\Http\Request;

/**
 * Free plan & onboarding. There are no trials any more: this lists the companies that are on a free plan,
 * how far their setup is, and gives a shortcut to upgrade them.
 */
class TrialController extends Controller
{
    public function index(Request $r)
    {
        $filter = in_array($r->query('filter'), ['new', 'suspended'], true) ? $r->query('filter') : 'all';

        $base = Tenant::query()->whereHas('plan', fn ($p) => $p->where('is_free', true));

        $apply = function ($q, string $f) {
            match ($f) {
                'new'       => $q->where('created_at', '>=', now()->subDays(7)),
                'suspended' => $q->whereIn('status', ['pending', 'suspended']),
                default     => null,
            };
        };
        $count = fn (string $f) => tap(clone $base, fn ($b) => $apply($b, $f))->count();

        $q = (clone $base)->with(['plan', 'companyConsole'])->withCount('admins')->latest('id');
        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhereHas('admins', fn ($a) => $a->where('email', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%")));
        }
        $apply($q, $filter);

        $companies = $q->paginate(9)->withQueryString();
        $owners = Admin::whereIn('tenant_id', $companies->pluck('id'))->orderBy('id')->get(['id', 'tenant_id', 'name', 'email'])
            ->unique('tenant_id')->keyBy('tenant_id');

        return view('superadminconsole.pages.console.trials.index', [
            'companies' => $companies, 'owners' => $owners, 'filter' => $filter, 'search' => (string) $r->query('q'),
            'counts' => ['all' => $count('all'), 'new' => $count('new'), 'suspended' => $count('suspended')],
            'paidThisMonth' => PlanPayment::where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth())->distinct()->count('tenant_id'),
        ]);
    }
}