<?php

namespace App\Models\Concerns;

use App\Models\LeadReminder;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * use HasFollowUps;   on Lead, Contact, Company, Deal (any model listed in LeadReminder::SUBJECTS).
 *
 *   $deal->followUps            // notes + follow-ups of this record only
 *   $deal->followUps()->notes()->latest()->get()
 */
trait HasFollowUps
{
    public static function bootHasFollowUps(): void
    {
        // notes / follow-ups go away with the record they belong to
        static::deleting(function ($model) {
            $model->followUps()->delete();
        });
    }

    public function followUps(): MorphMany
    {
        return $this->morphMany(LeadReminder::class, 'subject');
    }
}