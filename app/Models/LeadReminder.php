<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * A note or a follow-up that belongs to ANY record (lead, contact, company, deal).
 * Table name stays `lead_reminders` so nothing else has to be renamed.
 */
class LeadReminder extends Model
{
    /** alias stored in subject_type => model class. Add a new record type here and it works everywhere. */
    public const SUBJECTS = [
        'lead'    => Lead::class,
        'contact' => Contact::class,
        'company' => Company::class,
        'deal'    => Deal::class,
    ];

    protected $fillable = [
        'lead_id',
        'subject_type',
        'subject_id',
        'type',
        'note',
        'reminder_date',
        'reminder_time',
        'appointment_type',
        'status',
        'created_by',
        'read_at',
    ];

    protected $casts = [
        // plain "YYYY-MM-DD" in JSON (a bare `date` cast serialises as UTC ISO and shifts the day in the browser)
        'reminder_date' => 'date:Y-m-d',
        // notification centre: NULL = unread
        'read_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        Relation::morphMap(self::SUBJECTS);   // merges, safe to call more than once

        // old code that still passes only lead_id keeps working, and a lead-subject row always has lead_id too
        static::creating(function (LeadReminder $r) {
            if ($r->lead_id && ! $r->subject_type) {
                $r->subject_type = 'lead';
                $r->subject_id   = $r->lead_id;
            } elseif ($r->subject_type === 'lead' && ! $r->lead_id) {
                $r->lead_id = $r->subject_id;
            }
        });
    }

    /* ---------------------------------------------------------------- relations */

    public function subject(): MorphTo
    {
        return $this->morphTo('subject');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by');
    }

    /* ------------------------------------------------------------------- scopes */

    /**
     * Restrict reminders to what the given admin is allowed to see.
     * super_admin -> every reminder.
     * everyone else -> only reminders THEY personally created.
     */
    public function scopeVisibleTo(Builder $query, Admin $admin): Builder
    {
        if ($admin->role === 'super_admin') {
            return $query;
        }

        return $query->where('created_by', $admin->id);
    }

    /**
     * Only rows whose record (lead / contact / company / deal) the admin may open.
     * Replaces the old `whereHas('lead', visibleTo)` — that one hid every note that is not on a lead.
     */
    public function scopeOnVisibleSubjects(Builder $query, Admin $admin): Builder
    {
        return $query->where(function (Builder $w) use ($admin) {
            $w->whereNull('subject_type');   // very old rows, if any

            foreach (self::SUBJECTS as $type => $class) {
                $w->orWhere(function (Builder $x) use ($type, $class, $admin) {
                    $x->where('subject_type', $type)
                      ->whereIn('subject_id', $class::visibleTo($admin)->select((new $class)->getQualifiedKeyName()));
                });
            }
        });
    }

    public function scopeForSubject(Builder $query, string $type, int $id): Builder
    {
        return $query->where('subject_type', $type)->where('subject_id', $id);
    }

    /** Actual date/time follow-ups — these are the ones that alert and appear on the Reminders page. */
    public function scopeReminders(Builder $query): Builder
    {
        return $query->where('type', 'reminder');
    }

    public function scopeNotes(Builder $query): Builder
    {
        return $query->where('type', 'note');
    }

    /* ------------------------------------------------------------------ helpers */

    public static function resolveSubject(string $type, int $id, Admin $admin): Model
    {
        $class = self::SUBJECTS[$type] ?? null;
        abort_unless($class, 422, 'Unknown record type.');

        return $class::visibleTo($admin)->findOrFail($id);
    }

    /** {type, id, label, url} — what the UI shows as "this note belongs to …". */
    public static function subjectMeta(string $type, Model $m): array
    {
        return match ($type) {
            'lead'    => ['type' => 'lead',    'id' => $m->id, 'label' => $m->customer_name,       'url' => url("admin/leads/{$m->id}/view")],
            'contact' => ['type' => 'contact', 'id' => $m->id, 'label' => $m->name,                'url' => url('admin/contacts') . "?id={$m->id}"],
            'company' => ['type' => 'company', 'id' => $m->id, 'label' => $m->name,                'url' => url('admin/companies') . "?id={$m->id}"],
            'deal'    => ['type' => 'deal',    'id' => $m->id, 'label' => $m->name,                'url' => url('admin/deals') . "?deal={$m->id}"],
            default   => ['type' => $type,     'id' => $m->getKey(), 'label' => class_basename($m), 'url' => '#'],
        };
    }

    /** For the alarm popup / Reminders page: adds `subject_meta` and hides the heavy `subject` model. Needs ->with('subject'). */
    public function withSubjectMeta(): static
    {
        $this->setAttribute('subject_meta', $this->subject ? self::subjectMeta((string) $this->subject_type, $this->subject) : null);

        return $this->makeHidden('subject');
    }

    public function getIsMissedAttribute(): bool
    {
        if (in_array($this->status, ['completed', 'silent'], true) || ! $this->reminder_date) {
            return false;
        }

        $dateTime = Carbon::parse(
            $this->reminder_date->format('Y-m-d') . ' ' . ($this->reminder_time ?? '23:59:59')
        );

        return $dateTime->isPast();
    }
}