<?php

namespace App\Support;

use App\Models\PlanModule;
use App\Models\Tenant;

/**
 * The Integrations hub is built from modules. Any module flagged "Show in Integrations hub" in the console
 * appears here, in its category, with its availability (live / beta / coming soon) and whether this
 * company's plan includes it.
 */
class IntegrationCatalog
{
    /** Apps for the hub, for one company. */
    public static function for(?Tenant $tenant): array
    {
        $features = $tenant?->plan?->features ?? [];
        $usable = $tenant ? $tenant->isUsable() : true;

        return PlanModule::where('is_integration', true)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn ($m) => [
                'key' => $m->key,
                'name' => $m->label,
                'tagline' => $m->description,
                'icon' => $m->icon,
                'bg' => $m->brand_bg ?: '#EEF0F8',
                'fg' => $m->brand_fg ?: '#4338CA',
                'category' => $m->integration_category ?: 'other',
                'provider' => $m->integration_provider,
                'status' => $m->status ?: 'live',
                'in_plan' => $usable && in_array($m->key, $features, true),
            ])->values()->all();
    }

    /** Category list for the hub tabs: [{key,label,icon}] */
    public static function categories(): array
    {
        $out = [];
        foreach (config('integrations.categories', []) as $key => [$label, $icon]) {
            $out[] = ['key' => $key, 'label' => $label, 'icon' => $icon];
        }

        return $out;
    }

    /**
     * Server-side check for connecting a provider: the module linked to it must be live, switched on and in the plan.
     * When no module has been set up for the hub yet, everything stays allowed (old behaviour).
     */
    public static function providerAllowed(?Tenant $tenant, string $provider): bool
    {
        if (! PlanModule::where('is_integration', true)->exists()) {
            return true;
        }

        $m = PlanModule::where('is_integration', true)->where('is_active', true)
            ->where('integration_provider', $provider)->first();

        if (! $m || $m->status === 'coming_soon') {
            return false;
        }

        return $tenant && $tenant->isUsable() && in_array($m->key, $tenant->plan?->features ?? [], true);
    }
}