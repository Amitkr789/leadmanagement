<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class Task extends Model
{
    use HasFactory;

    /** Relations (+ columns) sent to the browser with every task, so the UI can show "Related to". */
    public const LINK_RELATIONS = [
        'deal:id,name,stage',
        'lead:id,customer_name,lead_type',
        'contact:id,name',
        'company:id,name',
    ];

    protected $fillable = [
        'tenant_id',
        'task_name',
        'description',
        'priority',
        'due_date',
        'status',
        'assigned_to',
        'assigned_by',
        'completed_at',
        'deal_id',
        'lead_id',
        'contact_id',
        'company_id',
    ];

    protected function casts(): array
    {
        return [
            // "Y-m-d" keeps the JSON value a plain date (no timezone shift in the browser)
            'due_date'     => 'date:Y-m-d',
            'completed_at' => 'datetime',
        ];
    }

    /* ---------------- Boot ---------------- */

    protected static function booted(): void
    {
        // When the tasks table has a tenant_id column, every new task gets it automatically — whichever
        // part of the app creates the task. The assignee's company is the authority, so a task can never
        // be stamped with one company while assigned to someone from another.
        static::creating(function (Task $task) {
            if (! static::hasTenantColumn() || $task->tenant_id) {
                return;
            }

            $task->tenant_id = $task->assigned_to
                ? Admin::withoutGlobalScopes()->whereKey($task->assigned_to)->value('tenant_id')
                : null;

            $task->tenant_id ??= auth('admin')->user()?->tenant_id;
        });
    }

    /* ---------------- Relationships ---------------- */

    public function assignee()
    {
        return $this->belongsTo(Admin::class, 'assigned_to');
    }

    public function assigner()
    {
        return $this->belongsTo(Admin::class, 'assigned_by');
    }

    public function deal()
    {
        return $this->belongsTo(Deal::class);
    }

    public function lead()
    {
        return $this->belongsTo(Lead::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function comments()
    {
        return $this->hasMany(TaskComment::class)->latest();
    }

    public function attachments()
    {
        return $this->hasMany(TaskAttachment::class)->latest();
    }

    public function activityLogs()
    {
        return $this->hasMany(TaskActivityLog::class)->latest();
    }

    public function checklistItems()
    {
        return $this->hasMany(TaskChecklistItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /* ---------------- Tenant isolation ---------------- */

    private static ?bool $tenantColumn = null;

    public static function hasTenantColumn(): bool
    {
        return self::$tenantColumn ??= Schema::hasColumn((new static)->getTable(), 'tenant_id');
    }

    /**
     * Only the tasks of ONE company. Uses tasks.tenant_id when that column exists; until then a task
     * belongs to the company of the admin it is assigned to. No tenant at all -> no rows.
     */
    public function scopeInTenant(Builder $query, $tenantId): Builder
    {
        $table = $this->getTable();

        if (! $tenantId) {
            return $query->whereRaw('1 = 0');
        }

        if (static::hasTenantColumn()) {
            return $query->where($table . '.tenant_id', $tenantId);
        }

        return $query->whereIn($table . '.assigned_to', function ($sub) use ($tenantId) {
            $sub->select('id')->from('admins')->where('tenant_id', $tenantId);
        });
    }

    /** A task id from the URL only resolves inside the signed-in admin's own company (anything else is a 404). */
    public function resolveRouteBinding($value, $field = null)
    {
        $admin = auth('admin')->user();

        if (! $admin) {
            return null;
        }

        return $this->newQuery()
            ->inTenant($admin->tenant_id)
            ->where($this->qualifyColumn($field ?? $this->getRouteKeyName()), $value)
            ->first();
    }

    /* ---------------- Scopes ---------------- */

    /**
     * Always limited to the admin's own company first. Inside the company a super admin sees every task
     * (their own and their users'); a regular admin only ever sees the tasks assigned to them — they
     * cannot see, edit, or assign work to anyone else.
     */
    public function scopeVisibleTo(Builder $query, Admin $admin): Builder
    {
        $query->inTenant($admin->tenant_id);

        if ($admin->isSuperAdmin()) {
            return $query;
        }

        return $query->where($this->getTable() . '.assigned_to', $admin->id);
    }

    /** Tasks that are not finished yet. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', 'completed');
    }

    /* ---------------- Helpers ---------------- */

    public function isOverdue(): bool
    {
        if (!$this->due_date || $this->status === 'completed') {
            return false;
        }

        return $this->due_date->lt(now()->startOfDay());
    }

    /** True when this task belongs to the admin's own company. */
    public function belongsToTenantOf(Admin $admin): bool
    {
        return $this->exists
            && static::query()->inTenant($admin->tenant_id)->whereKey($this->getKey())->exists();
    }

    public function canBeEditedBy(Admin $admin): bool
    {
        return $admin->isSuperAdmin() && $this->belongsToTenantOf($admin);
    }

    public function canBeUpdatedBy(Admin $admin): bool
    {
        if (! $this->belongsToTenantOf($admin)) {
            return false;
        }

        return $admin->isSuperAdmin() || (int) $this->assigned_to === (int) $admin->id;
    }
}