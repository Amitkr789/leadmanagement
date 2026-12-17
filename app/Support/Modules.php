<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Tenant;
use App\Services\Integrations\MailProviders;

/**
 * One place that answers "does this workspace's plan include module X?".
 *
 * A module is a key inside  plans.features  (the list Tenant::hasFeature() reads; keys are created on the owner's
 * Modules page — see PlanModule::STARTER_PACK).
 *
 * The Integrations hub + mail composer are unlocked by these modules (config/integrations.php):
 *     email    → every provider (Gmail, Yahoo, Outlook, Microsoft 365, Zoho, Custom SMTP)
 *     gmail    → Gmail only
 *     outlook  → Outlook.com and Microsoft 365 only
 * A plan with none of them gets the upgrade screen, 403 on the API, and the composer JS is never loaded.
 *
 *   Modules::enabled('integrations')        // hub / composer available at all?
 *   Modules::providers()                    // provider keys this workspace may connect and send from
 *   Modules::enabled('tasks')               // any other plan module key works too
 *
 * Admins without a tenant (platform owner / single-company installs) are never restricted.
 */
final class Modules
{
    /** Virtual module: true when the plan has ANY module that unlocks e-mail integrations. */
    public const INTEGRATIONS = 'integrations';

    /** Plan module that unlocks custom dashboards (several dashboards, add / remove widgets, share). Key made on the Modules page. */
    public const DASHBOARDS = 'dashboards';

    /** @var array<int|string, Tenant|false> tenant id => tenant, or false when the workspace is unusable / missing */
    private static array $cache = [];

    public static function enabled(string $module, ?Admin $admin = null): bool
    {
        $admin ??= auth('admin')->user();

        if (! $admin) {
            return false;
        }

        if (! ($admin->tenant_id ?? null)) {
            return true;                                   // no tenant → no plan restrictions
        }

        if ($module === self::INTEGRATIONS) {
            return self::providers($admin) !== [];
        }

        $tenant = self::tenant($admin);

        if ($tenant === false) {
            return false;
        }

        // Same source the sidebar uses (Tenant::enabledModules()) when the model has it; plain plan features otherwise.
        if (method_exists($tenant, 'enabledModules')) {
            return in_array($module, (array) $tenant->enabledModules(), true);
        }

        return $tenant->hasFeature($module);
    }

    /** @return string[] provider keys (see MailProviders) this admin's plan allows */
    public static function providers(?Admin $admin = null): array
    {
        $admin ??= auth('admin')->user();

        if (! $admin) {
            return [];
        }

        $all = MailProviders::keys();

        if (! ($admin->tenant_id ?? null)) {
            return $all;
        }

        $tenant = self::tenant($admin);

        if ($tenant === false) {
            return [];
        }

        if ($tenant->hasFeature(config('integrations.universal_module', 'email'))) {
            return $all;
        }

        $map = config('integrations.provider_modules', []);

        return array_values(array_filter($all, fn ($p) => isset($map[$p]) && $tenant->hasFeature($map[$p])));
    }

    private static function tenant(Admin $admin): Tenant|false
    {
        $id = $admin->tenant_id;

        if (array_key_exists($id, self::$cache)) {
            return self::$cache[$id];
        }

        try {
            $tenant = Tenant::with('plan')->find($id);

            return self::$cache[$id] = ($tenant && $tenant->isUsable()) ? $tenant : false;
        } catch (\Throwable $e) {
            report($e);

            return self::$cache[$id] = false;
        }
    }

    /** For tests / long-running workers. */
    public static function flush(): void
    {
        self::$cache = [];
    }
}