<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tenant extends Model
{
    protected $fillable = [
        'name',
        'plan_id',
        'status',
        'trial_ends_at',
        'subscription_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function companyConsole(): HasOne
    {
        return $this->hasOne(CompanyConsole::class, 'tenant_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'tenant_id');
    }

    // यदि आपका authentication Admin model से चलता है
    public function admins(): HasMany
    {
        return $this->hasMany(Admin::class, 'tenant_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'tenant_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CompanyActivity::class, 'tenant_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PlanPayment::class, 'tenant_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Plan Limits
    |--------------------------------------------------------------------------
    */

    public function seatLimit(): ?int
    {
        return $this->plan?->max_users;
    }

    public function branchLimit(): ?int
    {
        return $this->plan?->max_branches;
    }

    public function seatsUsed(): int
    {
        return $this->admins()->count();
    }


    public function hasFreeSeat(): bool
    {
        $limit = $this->seatLimit();

        return $limit === null || $this->seatsUsed() < $limit;
    }

    public function hasFreeBranch(): bool
    {
        $limit = $this->branchLimit();

        return $limit === null || $this->branchesUsed() < $limit;
    }

    /*
    |--------------------------------------------------------------------------
    | Feature / module access
    |--------------------------------------------------------------------------
    */

    public function hasFeature(string $feature): bool
    {
        return in_array($feature, $this->plan?->features ?? [], true);
    }

    /** Module keys this company may use right now. Empty when there is no usable plan. */
    public function enabledModules(): array
    {
        if (! $this->isUsable()) {
            return [];
        }

        // A "coming soon" module can be in a plan, but it is not usable until it goes live.
        return array_values(array_diff($this->plan?->features ?? [], PlanModule::comingSoonKeys()));
    }

    public function hasModule(string $key): bool
    {
        return in_array($key, $this->enabledModules(), true);
    }

    /** True when the company has at least one of the given module keys. */
    public function hasAnyModule(array $keys): bool
    {
        return (bool) array_intersect($keys, $this->enabledModules());
    }

    /*
    |--------------------------------------------------------------------------
    | Subscription Status
    |--------------------------------------------------------------------------
    */

    public function isSuspended(): bool
    {
        return in_array($this->status, ['pending', 'suspended'], true);
    }

    public function isExpired(): bool
    {
        return $this->status === 'expired'
            || ($this->status === 'trial' && $this->trial_ends_at?->isPast())
            || ($this->status === 'active' && $this->subscription_ends_at?->isPast());
    }

    public function isUsable(): bool
    {
        return !$this->isSuspended() && !$this->isExpired();
    }

    /** Days until the trial / paid period ends. null = nothing to count down (free plan, no plan). */
    public function daysLeft(): ?int
    {
        $end = match ($this->status) {
            'trial' => $this->trial_ends_at,
            'active' => $this->subscription_ends_at,
            default => null,
        };

        return $end ? max(0, (int) ceil(($end->getTimestamp() - time()) / 86400)) : null;
    }

    /*
    |--------------------------------------------------------------------------
    | Self-service plan rules
    |--------------------------------------------------------------------------
    */

    public function onFreePlan(): bool
    {
        return (bool) $this->plan?->is_free;
    }

    /** A paid plan that still has time left. A free plan must not replace it. */
    public function hasPaidTime(): bool
    {
        return $this->status === 'active'
            && ! $this->onFreePlan()
            && $this->subscription_ends_at?->isFuture() === true;
    }

    public function canStartFree(Plan $plan): bool
    {
        return $plan->is_free && $this->status !== 'suspended' && ! $this->hasPaidTime();
    }

    /** One free trial per company, and never for a company that already pays. */
    public function canStartTrial(Plan $plan): bool
    {
        return $plan->hasTrial()
            && $this->trial_ends_at === null
            && ! in_array($this->status, ['active', 'suspended'], true);
    }
}