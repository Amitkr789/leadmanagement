<?php
namespace App\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlanModule;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlanModuleController extends Controller
{
    public function index()
    {
        return view('superadminconsole.pages.console.modules.index', ['modules' => $this->rows()]);
    }

    public function store(Request $r)
    {
        $d = $this->validated($r);

        $module = PlanModule::create($this->attrs($r, $d) + [
            'key' => $this->uniqueKey($d['label']),
            // The plan modal's quick-create sends no is_active: new modules start active.
            'is_active' => $r->has('is_active') ? $r->boolean('is_active') : true,
            'sort_order' => (PlanModule::max('sort_order') ?? 0) + 1,
        ]);

        return $this->respond('Module "' . $module->label . '" created.', 201, [
            'module' => [
                'key' => $module->key,
                'label' => $module->label,
                'icon' => $module->icon,
                'destroy_url' => route('console.modules.destroy', $module),
            ],
        ]);
    }

    public function update(Request $r, PlanModule $module)
    {
        $d = $this->validated($r, $module);

        $module->update($this->attrs($r, $d, $module) + ['is_active' => $r->boolean('is_active')]);

        return $this->respond('Module updated.');
    }

    public function status(PlanModule $module)
    {
        $module->update(['is_active' => ! $module->is_active]);

        return $this->respond($module->is_active ? 'Module activated.' : 'Module switched off. Existing plans keep it.');
    }

    /** Quick change of availability (Live / Beta / Coming soon) from the list. */
    public function availability(Request $r, PlanModule $module)
    {
        $d = $r->validate(['status' => ['required', Rule::in(array_keys(PlanModule::STATUSES))]]);

        $module->update(['status' => $d['status']]);

        return $this->respond('"' . $module->label . '" is now ' . strtolower(PlanModule::STATUSES[$d['status']]) . '.');
    }

    public function bulkAvailability(Request $r)
    {
        $d = $r->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
            'status' => ['required', Rule::in(array_keys(PlanModule::STATUSES))],
        ]);

        $n = PlanModule::whereIn('id', $d['ids'])->update(['status' => $d['status']]);
        PlanModule::flushCache();

        return $this->respond($n . ' ' . Str::plural('module', $n) . ' marked as ' . strtolower(PlanModule::STATUSES[$d['status']]) . '.');
    }

    /** A module can be deleted as long as no plan includes it. */
    public function destroy(PlanModule $module)
    {
        $plans = $module->plansUsing();

        if ($plans->isNotEmpty()) {
            return response()->json([
                'message' => 'Used by ' . $plans->implode(', ') . '. Remove it from those plans first.',
            ], 422);
        }

        $module->delete();

        return $this->respond('Module deleted.');
    }

    public function bulkDestroy(Request $r)
    {
        $ids = $r->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ])['ids'];

        $plans = Plan::get(['id', 'name', 'features']);
        $deleted = 0;
        $skipped = [];

        foreach (PlanModule::whereIn('id', $ids)->get() as $m) {
            $inUse = $plans->contains(fn ($p) => in_array($m->key, $p->features ?? [], true));

            if ($inUse) {
                $skipped[] = $m->label;
                continue;
            }

            $m->delete();
            $deleted++;
        }

        if ($deleted === 0) {
            return response()->json([
                'message' => 'Nothing deleted. Used in plans: ' . implode(', ', $skipped) . '.',
            ], 422);
        }

        return $this->respond(
            $deleted . ' ' . Str::plural('module', $deleted) . ' deleted.'
            . ($skipped ? ' Skipped (used in plans): ' . implode(', ', $skipped) . '.' : '')
        );
    }

    /** Adds the HubSpot-style CRM modules that do not exist yet. Safe to press more than once. */
    public function starterPack()
    {
        $added = 0;
        $order = PlanModule::max('sort_order') ?? 0;

        foreach (PlanModule::STARTER_PACK as $key => $row) {
            [$label, $icon, $description] = $row;

            $exists = PlanModule::where('key', $key)->exists()
                || PlanModule::whereRaw('LOWER(label) = ?', [mb_strtolower($label)])->exists();

            if ($exists) {
                continue;
            }

            PlanModule::create([
                'key' => $key,
                'label' => $label,
                'icon' => $icon,
                'description' => $description,
                'is_active' => true,
                'sort_order' => ++$order,
            ] + PlanModule::metaAttributes($row[3] ?? []));
            $added++;
        }

        return $this->respond($added
            ? $added . ' CRM ' . Str::plural('module', $added) . ' added.'
            : 'The CRM starter pack is already added.');
    }

    private function uniqueKey(string $label): string
    {
        // "GPS Tracking" -> gps_tracking. The key is generated once and never changes.
        $base = Str::slug($label, '_') ?: 'module';
        $key = $base;
        $i = 2;

        while (PlanModule::where('key', $key)->exists()) {
            $key = $base . '_' . $i++;
        }

        return $key;
    }

    private function validated(Request $r, ?PlanModule $module = null): array
    {
        $d = $r->validate([
            'label' => 'required|string|max:40',
            'description' => 'nullable|string|max:120',
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^bi-[a-z0-9-]+$/'],
            'status' => ['nullable', Rule::in(array_keys(PlanModule::STATUSES))],
            'is_integration' => 'nullable|boolean',
            'integration_category' => ['nullable', Rule::in(array_keys(config('integrations.categories', [])))],
            'integration_provider' => ['nullable', Rule::in(array_keys(config('integrations.handlers', [])))],
            'brand_bg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'brand_fg' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $d['label'] = trim($d['label']);

        $taken = PlanModule::whereRaw('LOWER(label) = ?', [mb_strtolower($d['label'])])
            ->when($module, fn ($q) => $q->where('id', '!=', $module->id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages(['label' => 'A module with this name already exists.']);
        }

        // One connector belongs to one module, otherwise two modules would unlock the same app.
        if ($r->boolean('is_integration') && ! empty($d['integration_provider'])) {
            $used = PlanModule::where('integration_provider', $d['integration_provider'])
                ->when($module, fn ($q) => $q->where('id', '!=', $module->id))
                ->exists();

            if ($used) {
                throw ValidationException::withMessages(['integration_provider' => 'Another module already uses this connector.']);
            }
        }

        return $d;
    }

    /** Column values from the form. Integration fields are cleared when the module is not an integration. */
    private function attrs(Request $r, array $d, ?PlanModule $module = null): array
    {
        $int = $r->boolean('is_integration');

        return [
            'label' => $d['label'],
            'description' => $d['description'] ?? null,
            'icon' => $d['icon'] ?? ($module->icon ?? 'bi-puzzle'),
            'status' => $d['status'] ?? ($module->status ?? 'live'),
            'is_integration' => $int,
            'integration_category' => $int ? ($d['integration_category'] ?? 'other') : null,
            'integration_provider' => $int ? ($d['integration_provider'] ?? null) : null,
            'brand_bg' => $int ? ($d['brand_bg'] ?? null) : null,
            'brand_fg' => $int ? ($d['brand_fg'] ?? null) : null,
        ];
    }

    private function rows()
    {
        $plans = Plan::get(['id', 'name', 'features']);

        return PlanModule::orderBy('sort_order')->orderBy('id')->get()->each(function ($m) use ($plans) {
            $m->used_in = $plans
                ->filter(fn ($p) => in_array($m->key, $p->features ?? [], true))
                ->pluck('name')->values();
        });
    }

    private function respond(string $message, int $code = 200, array $extra = [])
    {
        return response()->json([
            'message' => $message,
            'list' => view('superadminconsole.pages.console.modules._list', ['modules' => $this->rows()])->render(),
        ] + $extra, $code);
    }
}