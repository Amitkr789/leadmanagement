<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Integration extends Model
{
    protected $fillable = [
        'tenant_id', 'admin_id', 'kind', 'provider', 'email', 'display_name', 'status', 'last_error',
        'is_default', 'is_shared', 'credentials', 'settings', 'sent_count', 'last_used_at', 'last_tested_at',
    ];

    /** The password must never leave the server, not even by accident in a toArray()/json response. */
    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'credentials'    => 'encrypted:array',   // encrypted with APP_KEY — keep it safe / never rotate without re-connecting
            'settings'       => 'array',
            'is_default'     => 'boolean',
            'is_shared'      => 'boolean',
            'last_used_at'   => 'datetime',
            'last_tested_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    public function emails(): HasMany
    {
        return $this->hasMany(IntegrationEmail::class);
    }

    /** Accounts of the admin's workspace that the admin may SEND from: their own + the ones shared with the team. */
    public function scopeUsableBy(Builder $q, Admin $admin): Builder
    {
        return $q->where('tenant_id', $admin->tenant_id)
            ->where(fn (Builder $w) => $w->where('admin_id', $admin->id)->orWhere('is_shared', true));
    }

    /** Accounts the admin may SEE on the hub: super admin sees the whole workspace, others the usable ones. */
    public function scopeVisibleTo(Builder $q, Admin $admin): Builder
    {
        return $admin->isSuperAdmin()
            ? $q->where('tenant_id', $admin->tenant_id)
            : $q->usableBy($admin);
    }

    public function canBeManagedBy(Admin $admin): bool
    {
        return $this->tenant_id == $admin->tenant_id
            && ($this->admin_id === $admin->id || $admin->isSuperAdmin());
    }

    /** Shape sent to the browser — no secrets. */
    public function toClient(?Admin $viewer = null): array
    {
        $s = $this->settings ?? [];

        return [
            'id'           => $this->id,
            'kind'         => $this->kind,
            'provider'     => $this->provider,
            'email'        => $this->email,
            'display_name' => $this->display_name,
            'status'       => $this->status,
            'last_error'   => $this->last_error,
            'is_default'   => $this->is_default,
            'is_shared'    => $this->is_shared,
            'host'         => $s['host'] ?? null,
            'port'         => $s['port'] ?? null,
            'encryption'   => $s['encryption'] ?? null,
            'signature'    => $s['signature'] ?? '',
            'sent_count'   => $this->sent_count,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'connected_at' => $this->created_at?->toIso8601String(),
            'owner_name'   => $this->relationLoaded('owner') ? $this->owner?->name : null,
            'mine'         => $viewer ? $this->admin_id === $viewer->id : null,
            'can_manage'   => $viewer ? $this->canBeManagedBy($viewer) : null,
        ];
    }
}