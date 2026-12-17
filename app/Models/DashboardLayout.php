<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One saved dashboard: a named, ordered list of widgets with their widths.
 * Widget ids / widths are validated against config/dashboard.php (see DashboardLayoutController).
 */
class DashboardLayout extends Model
{
    protected $fillable = ['tenant_id', 'owner_id', 'name', 'layout', 'is_primary', 'is_default', 'is_shared'];

    protected $casts = [
        'layout' => 'array',
        'is_primary' => 'boolean',
        'is_default' => 'boolean',
        'is_shared' => 'boolean',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'owner_id');
    }

    /** Mine, plus (when $withShared) the ones colleagues in the same workspace shared. */
    public function scopeVisibleTo(Builder $q, Admin $admin, bool $withShared = true): Builder
    {
        return $q->where(function (Builder $w) use ($admin, $withShared) {
            $w->where('owner_id', $admin->id);

            if ($withShared) {
                // Shared dashboards never cross a company boundary; an admin with no workspace sees only their own.
                if ($admin->tenant_id ?? null) {
                    $w->orWhere(function (Builder $s) use ($admin) {
                        $s->where('is_shared', true)->where('tenant_id', $admin->tenant_id);
                    });
                }
            }
        });
    }
}