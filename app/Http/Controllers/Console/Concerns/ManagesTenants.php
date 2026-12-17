<?php

namespace App\Http\Controllers\Console\Concerns;

use App\Models\{CompanyActivity, Tenant};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Log, Schema};
use Illuminate\Support\Str;

/**
 * Shared tenant actions for the console (used by TenantController pages and CompanyController modal).
 * Every do*() returns null on success, or a plain-English reason it could not be done.
 */
trait ManagesTenants
{


    /** Each do*() returns null on success, or a plain-English reason it could not be done. */

    protected function doSuspend(Tenant $t): ?string
    {
        if ($t->status === 'suspended') return 'Already suspended.';
        $t->update(['status' => 'suspended']);
        $this->log($t, 'suspended', 'Tenant suspended. Staff can no longer sign in.');
        return null;
    }

    protected function doReactivate(Tenant $t): ?string
    {
        $t->loadMissing('plan');
        $to = $t->plan?->is_free ? 'active'
            : ($t->subscription_ends_at?->isFuture() ? 'active' : ($t->trial_ends_at?->isFuture() ? 'trial' : null));

        if (!$to) return 'Validity has ended. Extend it first, then reactivate.';
        $t->update(['status' => $to]);
        $this->log($t, 'reactivated', "Tenant reactivated ({$to})");
        return null;
    }

    protected function doExtend(Tenant $t, int $days): ?string
    {
        $t->loadMissing('plan');
        if ($t->plan?->is_free) return 'A free plan has no validity to extend.';

        $col  = ($t->status === 'trial' || !$t->subscription_ends_at) ? 'trial_ends_at' : 'subscription_ends_at';
        $base = $t->{$col}?->isFuture() ? $t->{$col} : now();
        $new  = $base->copy()->addDays($days);

        $attrs = [$col => $new];
        if ($t->status === 'expired') $attrs['status'] = $col === 'trial_ends_at' ? 'trial' : 'active';
        $t->update($attrs);

        $this->log($t, 'extended', "Validity extended by {$days} days (now ends {$new->format('d M Y')})");
        return null;
    }

    protected function doDelete(Tenant $t): ?string
    {
        try {
            DB::transaction(function () use ($t) {
                if ($cc = $t->companyConsole) {
                    if (class_exists(\App\Models\Branch::class)) $cc->branches()->delete();
                    $cc->delete();
                }
                foreach (['activities', 'invoices', 'payments', 'users', 'admins'] as $rel) {
                    $relation = $t->{$rel}();
                    if ($this->linked($relation)) $relation->delete();   // skip tables that have no tenant_id column yet
                }
                $t->delete();
            });
            return null;
        } catch (\Throwable $e) {
            Log::error('Tenant delete failed', ['tenant' => $t->id, 'error' => $e->getMessage()]);
            return 'Could not delete: ' . Str::limit($e->getMessage(), 180) . ' (other tables still point to this tenant; add ON DELETE CASCADE or remove that data first).';
        }
    }

    /** True when the related table really has the relation's foreign key column (e.g. tenant_id). */
    protected function linked(\Illuminate\Database\Eloquent\Relations\HasMany $relation): bool
    {
        return Schema::hasColumn($relation->getRelated()->getTable(), $relation->getForeignKeyName());
    }

    /** Activity logging must never break the real action. */
    protected function log(Tenant $t, string $type, string $message): void
    {
        try {
            CompanyActivity::log($t, $type, $message);
        } catch (\Throwable $e) {
            Log::warning('Tenant activity log failed', ['tenant' => $t->id, 'error' => $e->getMessage()]);
        }
    }

    /** Real state, not just the stored column: a trial past its end date is "expired". */
    protected function displayStatus(Tenant $t): string
    {
        if ($t->isSuspended()) return $t->status;   // pending | suspended
        if ($t->isExpired())   return 'expired';
        return $t->status;
    }

    protected function filterStatus(Builder $q, string $s): void
    {
        $open = fn (string $col) => fn ($w) => $w->whereNull($col)->orWhere($col, '>', now());

        match ($s) {
            'active'    => $q->where('status', 'active')->where($open('subscription_ends_at')),
            'trial'     => $q->where('status', 'trial')->where($open('trial_ends_at')),
            'suspended' => $q->whereIn('status', ['pending', 'suspended']),
            'expired'   => $q->where(fn ($w) => $w->where('status', 'expired')
                ->orWhere(fn ($x) => $x->where('status', 'trial')->where('trial_ends_at', '<=', now()))
                ->orWhere(fn ($x) => $x->where('status', 'active')->where('subscription_ends_at', '<=', now()))),
            'expiring'  => $q->where(fn ($w) => $w
                ->where(fn ($x) => $x->where('status', 'active')->whereBetween('subscription_ends_at', [now(), now()->addDays(7)]))
                ->orWhere(fn ($x) => $x->where('status', 'trial')->whereBetween('trial_ends_at', [now(), now()->addDays(7)]))),
            default     => null,
        };
    }
}