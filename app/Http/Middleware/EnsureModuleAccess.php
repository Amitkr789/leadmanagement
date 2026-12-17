<?php

namespace App\Http\Middleware;

use App\Models\PlanModule;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * One gate for the whole company area. Two jobs:
 *  1. No usable plan  -> send the super admin to Plan & billing (everyone else to the inactive page).
 *  2. A page whose module is not in the company's plan -> "not in your plan" (403).
 * The URL -> module rules live in config/modules.php.
 */
class EnsureModuleAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('admin', 'admin/*')) {
            return $next($request);
        }

        $admin = Auth::guard('admin')->user();
        $tenant = $admin?->tenant;

        // Guests (the auth middleware deals with them) and admins without a company are never restricted.
        if (! $tenant) {
            return $next($request);
        }

        $rule = $this->ruleFor($request);

        if ($rule === '*') {
            return $next($request);
        }

        if (! $tenant->isUsable()) {
            return $this->noPlan($request, $admin->isSuperAdmin());
        }

        if ($rule === null || $tenant->hasAnyModule((array) $rule)) {
            return $next($request);
        }

        return $this->locked($request, (array) $rule, $admin->isSuperAdmin());
    }

    private function ruleFor(Request $request): string|array|null
    {
        foreach (config('modules.paths', []) as $pattern => $rule) {
            if ($request->is($pattern)) {
                return $rule;
            }
        }

        return null;
    }

    private function noPlan(Request $request, bool $isSuper): Response
    {
        $target = $isSuper ? route('workspace.plan') : route('workspace.inactive');

        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => 'Your company does not have an active plan.', 'redirect' => $target], 402);
        }

        return redirect($target);
    }

    private function locked(Request $request, array $keys, bool $isSuper): Response
    {
        $mods = PlanModule::whereIn('key', $keys)->get(['key', 'label', 'status']);
        $labels = $mods->pluck('label')->all();
        $name = $labels ? implode(' / ', $labels) : 'This feature';
        $soon = $mods->isNotEmpty() && $mods->every(fn ($m) => $m->status === 'coming_soon');

        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $soon ? "{$name} is coming soon." : "{$name} is not part of your plan."], 403);
        }

        return response()->view('pages.module-locked', [
            'moduleName' => $name, 'moduleKeys' => $keys, 'isSuper' => $isSuper, 'comingSoon' => $soon,
        ], 403);
    }
}