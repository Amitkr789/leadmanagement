<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationEmail extends Model
{
    protected $fillable = [
        'tenant_id', 'integration_id', 'admin_id', 'lead_id', 'contact_id', 'company_id', 'deal_id',
        'from_email', 'to', 'cc', 'bcc', 'subject', 'body_html', 'attachments', 'status', 'error', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'to' => 'array', 'cc' => 'array', 'bcc' => 'array', 'attachments' => 'array', 'sent_at' => 'datetime',
        ];
    }

    public function integration(): BelongsTo
    {
        return $this->belongsTo(Integration::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }
}