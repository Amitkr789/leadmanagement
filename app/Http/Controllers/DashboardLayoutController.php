<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\DashboardLayout;
use App\Support\Modules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Saves how each admin arranged their dashboard.
 *
 *   Everyone (any plan)      : drag to re-order and resize the widgets on THEIR dashboard — saved per user.
 *   Plan has "dashboards"    : + add / remove widgets, create several dashboards, rename, duplicate,
 *                              share with the workspace (read-only for others), choose which one opens first.
 *
 * Widgets and widths are validated against config/dashboard.php; nothing the browser sends is trusted.
 */
class DashboardLayoutController extends Controller
{
    private function me(): Admin
    {
        return Auth::guard('admin')->user();
    }

    /* ======================================================================================== */
    /*  Helpers (public static: DashboardController@index uses boot() to render the page)        */
    /* ======================================================================================== */

    /** Widget catalogue the browser may use (super-only widgets are hidden from everyone else). */
    public static function catalog(Admin $a): array
    {
        $out = [];

        foreach (config('dashboard.widgets', []) as $id => $w) {
            if (! empty($w['super']) && ! $a->isSuperAdmin()) {
                continue;
            }
            $out[$id] = ['id' => $id] + $w;
        }

        return $out;
    }

    /** Lenient: drops unknown / duplicate / not-allowed widgets and fixes widths. Used when READING stored layouts. */
    public static function clean($layout, Admin $a): array
    {
        $catalog = self::catalog($a);
        $widths = config('dashboard.widths', [3, 4, 6, 8, 12]);
        $max = (int) config('dashboard.max_widgets_per_dashboard', 30);
        $seen = [];
        $out = [];

        foreach ((array) $layout as $item) {
            $id = is_array($item) ? ($item['id'] ?? null) : null;

            if (! is_string($id) || ! isset($catalog[$id]) || isset($seen[$id])) {
                continue;
            }

            $def = $catalog[$id];
            $w = (int) ($item['w'] ?? $def['w']);

            if (! in_array($w, $widths, true) || $w < $def['min'] || $w > $def['max']) {
                $w = $def['w'];
            }

            $seen[$id] = true;
            $out[] = ['id' => $id, 'w' => $w];

            if (count($out) >= $max) {
                break;
            }
        }

        return $out;
    }

    /** Strict: returns [layout, null] or [null, "message"]. Used when WRITING. */
    private static function validateWidgets($widgets, Admin $a): array
    {
        if (! is_array($widgets) || ! array_is_list($widgets)) {
            return [null, 'The layout must be a list of widgets.'];
        }

        if (count($widgets) > (int) config('dashboard.max_widgets_per_dashboard', 30)) {
            return [null, 'Too many widgets on one dashboard.'];
        }

        $catalog = self::catalog($a);
        $widths = config('dashboard.widths', [3, 4, 6, 8, 12]);
        $seen = [];
        $out = [];

        foreach ($widgets as $item) {
            $id = is_array($item) ? ($item['id'] ?? null) : null;

            if (! is_string($id) || ! isset($catalog[$id])) {
                return [null, 'Unknown widget.'];
            }

            if (isset($seen[$id])) {
                return [null, 'A widget can only be added once per dashboard.'];
            }

            $def = $catalog[$id];
            $w = $item['w'] ?? null;

            if (! is_int($w) && ! (is_string($w) && ctype_digit($w))) {
                return [null, 'Invalid width.'];
            }

            $w = (int) $w;

            if (! in_array($w, $widths, true) || $w < $def['min'] || $w > $def['max']) {
                return [null, "“{$def['title']}” cannot be that wide."];
            }

            $seen[$id] = true;
            $out[] = ['id' => $id, 'w' => $w];
        }

        return [$out, null];
    }

    private static function ensurePrimary(Admin $a): DashboardLayout
    {
        $row = DashboardLayout::where('owner_id', $a->id)->where('is_primary', true)->first();

        if ($row) {
            return $row;
        }

        return DashboardLayout::create([
            'tenant_id' => $a->tenant_id ?? null,
            'owner_id' => $a->id,
            'name' => 'My dashboard',
            'layout' => self::clean(config('dashboard.default', []), $a),
            'is_primary' => true,
            'is_default' => ! DashboardLayout::where('owner_id', $a->id)->where('is_default', true)->exists(),
        ]);
    }

    private static function client(DashboardLayout $d, Admin $viewer): array
    {
        $mine = (int) $d->owner_id === (int) $viewer->id;

        return [
            'id' => $d->id,
            'name' => $d->name,
            'layout' => self::clean($d->layout, $viewer),
            'is_primary' => $d->is_primary,
            'is_default' => $mine && $d->is_default,
            'is_shared' => $d->is_shared,
            'mine' => $mine,
            'owner' => $mine ? null : ($d->owner?->name ?? 'Teammate'),
        ];
    }

    /** Everything the dashboard page needs to draw itself (no extra request on load). */
    public static function boot(Admin $a): array
    {
        $can = Modules::enabled(Modules::DASHBOARDS, $a);
        $primary = self::ensurePrimary($a);

        // Without the module only the personal dashboard exists; other saved dashboards stay safely stored but hidden.
        $rows = $can
            ? DashboardLayout::visibleTo($a)->with('owner:id,name')->orderByDesc('is_primary')->orderBy('id')->get()
            : collect([$primary]);

        $mine = $rows->where('owner_id', $a->id);
        $active = ($mine->firstWhere('is_default', true) ?? $primary)->id;

        return [
            'can_custom' => $can,
            'active' => $active,
            'dashboards' => $rows->map(fn ($d) => self::client($d, $a))->values()->all(),
            'catalog' => array_values(self::catalog($a)),
            'default_layout' => self::clean(config('dashboard.default', []), $a),
            'widths' => config('dashboard.widths'),
            'limits' => [
                'dashboards' => (int) config('dashboard.max_dashboards_per_admin', 15),
                'name' => (int) config('dashboard.name_max', 60),
            ],
        ];
    }

    private function locked(string $msg = 'Custom dashboards are not part of your plan.'): JsonResponse
    {
        return response()->json(['success' => false, 'code' => 'module_locked', 'message' => $msg], 403);
    }

    private function fail(string $msg, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $msg], $status);
    }

    /** Own dashboard by id, or null. */
    private function mineOrNull(int $id): ?DashboardLayout
    {
        return DashboardLayout::where('owner_id', $this->me()->id)->find($id);
    }

    private function nameOrError(Request $r): array
    {
        $name = trim((string) $r->input('name', ''));
        $name = preg_replace('/\s+/u', ' ', $name);
        $max = (int) config('dashboard.name_max', 60);

        if ($name === '' || mb_strlen($name) > $max) {
            return [null, "Give the dashboard a name (up to {$max} characters)."];
        }

        return [$name, null];
    }

    /* ======================================================================================== */
    /*  Endpoints                                                                                */
    /* ======================================================================================== */

    public function index(): JsonResponse
    {
        return response()->json(['success' => true] + self::boot($this->me()));
    }

    /** New dashboard (needs the module): blank, the default set, or a copy of one the admin can see. */
    public function store(Request $request): JsonResponse
    {
        $me = $this->me();

        if (! Modules::enabled(Modules::DASHBOARDS, $me)) {
            return $this->locked();
        }

        [$name, $err] = $this->nameOrError($request);
        if ($err) {
            return $this->fail($err);
        }

        $limit = (int) config('dashboard.max_dashboards_per_admin', 15);
        if (DashboardLayout::where('owner_id', $me->id)->count() >= $limit) {
            return $this->fail("You can have up to {$limit} dashboards. Delete one to create another.");
        }

        if ($request->filled('copy_from')) {
            $src = DashboardLayout::visibleTo($me)->find((int) $request->input('copy_from'));
            if (! $src) {
                return $this->fail('That dashboard was not found.', 404);
            }
            $layout = self::clean($src->layout, $me);
        } else {
            $layout = $request->input('template') === 'blank' ? [] : self::clean(config('dashboard.default', []), $me);
        }

        $d = DashboardLayout::create([
            'tenant_id' => $me->tenant_id ?? null,
            'owner_id' => $me->id,
            'name' => $name,
            'layout' => $layout,
            'is_primary' => false,
            'is_default' => false,
            'is_shared' => false,
        ]);

        return response()->json(['success' => true, 'message' => 'Dashboard created.', 'dashboard' => self::client($d->load('owner:id,name'), $me)], 201);
    }

    /** Partial update: name, widgets (order / sizes / which ones), is_shared. Owner only. */
    public function update(Request $request, int $id): JsonResponse
    {
        $me = $this->me();
        $d = $this->mineOrNull($id);

        if (! $d) {
            return $this->fail('Dashboard not found.', 404);
        }

        $can = Modules::enabled(Modules::DASHBOARDS, $me);

        if (! $d->is_primary && ! $can) {
            return $this->locked();
        }

        if ($request->has('name')) {
            if (! $can) {
                return $this->locked('Renaming dashboards is not part of your plan.');
            }
            [$name, $err] = $this->nameOrError($request);
            if ($err) {
                return $this->fail($err);
            }
            $d->name = $name;
        }

        if ($request->has('is_shared')) {
            if (! $can) {
                return $this->locked('Sharing dashboards is not part of your plan.');
            }
            $d->is_shared = $request->boolean('is_shared');
        }

        if ($request->has('widgets')) {
            [$layout, $err] = self::validateWidgets($request->input('widgets'), $me);
            if ($err) {
                return $this->fail($err);
            }

            // Re-ordering and resizing is for everyone; adding / removing widgets needs the module.
            if (! $can) {
                $now = array_column(self::clean($d->layout, $me), 'id');
                $new = array_column($layout, 'id');
                sort($now);
                sort($new);

                if ($now !== $new) {
                    return $this->locked('Adding or removing widgets needs the Dashboards module.');
                }
            }

            $d->layout = $layout;
        }

        $d->save();

        return response()->json(['success' => true, 'dashboard' => self::client($d->load('owner:id,name'), $me)]);
    }

    /** Open this dashboard first next time. */
    public function makeDefault(int $id): JsonResponse
    {
        $me = $this->me();
        $d = $this->mineOrNull($id);

        if (! $d) {
            return $this->fail('Dashboard not found.', 404);
        }

        if (! $d->is_primary && ! Modules::enabled(Modules::DASHBOARDS, $me)) {
            return $this->locked();
        }

        DashboardLayout::where('owner_id', $me->id)->update(['is_default' => false]);
        $d->forceFill(['is_default' => true])->save();

        return response()->json(['success' => true, 'message' => 'This dashboard will open first.', 'active' => $d->id]);
    }

    /** Back to the standard widget set. */
    public function reset(int $id): JsonResponse
    {
        $me = $this->me();
        $d = $this->mineOrNull($id);

        if (! $d) {
            return $this->fail('Dashboard not found.', 404);
        }

        if (! $d->is_primary && ! Modules::enabled(Modules::DASHBOARDS, $me)) {
            return $this->locked();
        }

        $d->layout = self::clean(config('dashboard.default', []), $me);
        $d->save();

        return response()->json(['success' => true, 'message' => 'Dashboard reset.', 'dashboard' => self::client($d->load('owner:id,name'), $me)]);
    }

    public function destroy(int $id): JsonResponse
    {
        $me = $this->me();

        if (! Modules::enabled(Modules::DASHBOARDS, $me)) {
            return $this->locked();
        }

        $d = $this->mineOrNull($id);

        if (! $d) {
            return $this->fail('Dashboard not found.', 404);
        }

        if ($d->is_primary) {
            return $this->fail('Your main dashboard cannot be deleted — you can reset it instead.', 409);
        }

        $wasDefault = $d->is_default;
        $d->delete();

        $primary = self::ensurePrimary($me);
        if ($wasDefault) {
            $primary->forceFill(['is_default' => true])->save();
        }

        return response()->json(['success' => true, 'message' => 'Dashboard deleted.', 'active' => $primary->id]);
    }
}