<?php

namespace App\Models\Concerns;

use App\Models\Task;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Add to Deal, Lead, Contact and Company:
 *
 *     use App\Models\Concerns\HasTasks;
 *     class Deal extends Model { use HasTasks; ... }
 *
 * Then:  $deal->tasks   /   $contact->tasks()->open()->count()   /   $lead->tasks()->where('due_date', today())->get()
 * The foreign key comes from the class name (deal_id, lead_id, contact_id, company_id).
 */
trait HasTasks
{
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, Str::snake(class_basename($this)) . '_id')->latest('id');
    }
}