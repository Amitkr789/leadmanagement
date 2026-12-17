<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $guarded = [];

    /**
     * Every module a plan can include. They are all created by the owner on the Modules page.
     * $withInactive = false: modules offered when building a plan (active only).
     * $withInactive = true : every module, for showing labels and validating saved plans.
     *
     * @return array<string, array{label:string, icon:string, description:?string, active:bool, status:string, is_integration:bool, id:int}>
     */
    public static function featureMap(bool $withInactive = false): array
    {
        $rows = PlanModule::orderBy('sort_order')->orderBy('id')->get();
        $map = [];

        foreach ($rows as $m) {
            if (! $withInactive && ! $m->is_active) {
                continue;
            }

            $map[$m->key] = [
                'label' => $m->label,
                'icon' => $m->icon,
                'description' => $m->description,
                'active' => (bool) $m->is_active,
                'status' => $m->status ?: 'live',
                'is_integration' => (bool) $m->is_integration,
                'id' => $m->id,
            ];
        }

        return $map;
    }

    protected function casts(): array
    {
        return [
            'features'   => 'array',
            'is_popular' => 'boolean',
            'is_active'  => 'boolean',
            'is_free'    => 'boolean',
            'trial_days' => 'integer',
        ];
    }

    public function scopeActive($q) { return $q->where('is_active', true); }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'plan_id');
    }

    public function hasTrial(): bool
    {
        return ! $this->is_free && $this->trial_days > 0;
    }

    /** Months the customer does not pay for on yearly billing, derived from the real prices. */
    public function getYearlySavingsMonthsAttribute(): float
    {
        if ($this->is_free || $this->monthly_price <= 0) {
            return 0.0;
        }

        return max(0.0, round(12 - $this->yearly_price / $this->monthly_price, 1));
    }

    /**
     * Tenant columns for a company that just picked this plan.
     * Usage: Tenant::create(['name' => $name, 'plan_id' => $plan->id] + $plan->startingState());
     */
    public function startingState(): array
    {
        if ($this->is_free) {
            return ['status' => 'active', 'trial_ends_at' => null, 'subscription_ends_at' => null];
        }

        if ($this->trial_days > 0) {
            return ['status' => 'trial', 'trial_ends_at' => now()->addDays($this->trial_days), 'subscription_ends_at' => null];
        }

        return ['status' => 'pending', 'trial_ends_at' => null, 'subscription_ends_at' => null];
    }
}