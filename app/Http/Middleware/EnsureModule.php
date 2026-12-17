<?php

namespace App\Http\Middleware;

use App\Support\Modules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks a route unless the signed-in admin's plan includes the module.
 *
 *   Route::middleware([\App\Http\Middleware\EnsureModule::class . ':integrations'])->group(...)
 *
 * (or register an alias  'module' => EnsureModule::class  in bootstrap/app.php and write  'module:integrations').
 */
class EnsureModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (Modules::enabled($module)) {
            return $next($request);
        }

        $message = 'Your current plan does not include this module. Upgrade your plan to use it.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'code' => 'module_locked', 'module' => $module, 'message' => $message], 403);
        }

        abort(403, $message);
    }
}