<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Task;
use App\Models\TaskActivityLog;
use App\Models\TaskChecklistItem;
use App\Notifications\TaskAssignedNotification;
use App\Notifications\TaskCommentedNotification;
use App\Notifications\TaskStatusUpdatedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    private const STATUSES   = ['pending', 'in_progress', 'completed', 'reverted', 'on_hold'];
    private const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    /* =========================================================
     |  Page
     * ========================================================= */

    public function index()
    {
        $admin = auth('admin')->user();

        return view('pages.tasks.index', [
            // the assignee list only ever holds people of the SAME company
            'admins'       => $admin->tenant_id
                ? Admin::withoutGlobalScopes()->where('tenant_id', $admin->tenant_id)->where('status', 'active')->orderBy('name')->get(['id', 'name'])
                : collect(),
            'priorities'   => self::PRIORITIES,
            'statuses'     => self::STATUSES,
            'isSuperAdmin' => $admin->isSuperAdmin(),
        ]);
    }

    /* =========================================================
     |  List + stats (JSON, scoped by role)
     * ========================================================= */

    public function data(Request $request)
    {
        $admin = auth('admin')->user();

        $tasks = $this->taskQuery($admin)->latest()->latest('id')->get();

        return response()->json([
            'success' => true,
            'tasks'   => $tasks,
            'current_admin' => [
                'id'             => $admin->id,
                'name'           => $admin->name,
                'is_super_admin' => $admin->isSuperAdmin(),
            ],
            'stats' => [
                'total'       => $tasks->count(),
                'pending'     => $tasks->where('status', 'pending')->count(),
                'in_progress' => $tasks->where('status', 'in_progress')->count(),
                'on_hold'     => $tasks->where('status', 'on_hold')->count(),
                'completed'   => $tasks->where('status', 'completed')->count(),
                'reverted'    => $tasks->where('status', 'reverted')->count(),
                'overdue'     => $tasks->filter->isOverdue()->count(),
            ],
        ]);
    }

    /* =========================================================
     |  Create — super admin only
     * ========================================================= */

    public function store(Request $request)
    {
        $admin = auth('admin')->user();

        if (!$admin->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Only a super admin can create and assign tasks.'], 403);
        }

        $data = $request->validate([
            'task_name'    => 'required|string|max:255',
            'description'  => 'nullable|string',
            'priority'     => 'required|in:' . implode(',', self::PRIORITIES),
            'due_date'     => 'nullable|date',
            'assigned_to'  => ['required', $this->assigneeRule($admin)],
            'related_type' => 'nullable|in:deal,lead,contact',
            'related_id'   => 'nullable|integer',
        ]);

        $links = $this->resolveLinks($admin, $data['related_type'] ?? null, $data['related_id'] ?? null);

        $task = Task::create(Arr::except($data, ['related_type', 'related_id']) + $links + [
            'assigned_by' => $admin->id,
            'status'      => 'pending',
        ]);

        $this->log($task, $admin, 'created', "{$admin->name} created this task.");
        $this->log($task, $admin, 'assigned', "{$admin->name} assigned this task to {$task->assignee->name}.");
        if (array_filter($links)) {
            $this->log($task, $admin, 'linked', "{$admin->name} linked this task to " . $this->linkLabel($task) . '.');
        }

        if ($task->assignee && $task->assignee->id !== $admin->id) {
            $task->assignee->notify(new TaskAssignedNotification($task));
        }

        return response()->json([
            'success' => true,
            'message' => 'Task created and assigned.',
            'task'    => $this->hydrate($task),
        ]);
    }

    /* =========================================================
     |  Update details / reassign / re-link — super admin only
     * ========================================================= */

    public function update(Request $request, Task $task)
    {
        $admin = auth('admin')->user();

        if (!$admin->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Only a super admin can edit or reassign a task.'], 403);
        }

        $data = $request->validate([
            'task_name'    => 'required|string|max:255',
            'description'  => 'nullable|string',
            'priority'     => 'required|in:' . implode(',', self::PRIORITIES),
            'due_date'     => 'nullable|date',
            'assigned_to'  => ['required', $this->assigneeRule($admin)],
            'related_type' => 'nullable|in:deal,lead,contact',
            'related_id'   => 'nullable|integer',
        ]);

        $payload   = Arr::except($data, ['related_type', 'related_id']);
        $relinked  = false;
        $links     = [];

        // the draggable task window always sends related_type (null = "no link"); older callers don't send it at all
        if ($request->has('related_type')) {
            $links    = $this->resolveLinks($admin, $data['related_type'] ?? null, $data['related_id'] ?? null);
            $before   = array_map('intval', $task->only(['deal_id', 'lead_id', 'contact_id', 'company_id']));
            $relinked = $before !== array_map('intval', $links);
            $payload += $links;
        }

        // (int) on both sides: the request sends "3", the DB holds 3 — a strict
        // comparison of the raw values would log a reassignment on every edit.
        $previousAssignee = (int) $task->assigned_to;
        $task->update($payload);

        $this->log($task, $admin, 'updated', "{$admin->name} updated this task's details.");

        if ($previousAssignee !== (int) $task->assigned_to) {
            $this->log($task, $admin, 'assigned', "{$admin->name} reassigned this task to {$task->assignee->name}.");
            if ($task->assignee && $task->assignee->id !== $admin->id) {
                $task->assignee->notify(new TaskAssignedNotification($task));
            }
        }

        if ($relinked) {
            $task->unsetRelations();
            $this->log($task, $admin, 'linked', array_filter($links)
                ? "{$admin->name} linked this task to " . $this->linkLabel($task) . '.'
                : "{$admin->name} removed the link to a record.");
        }

        return response()->json([
            'success' => true,
            'message' => 'Task updated.',
            'task'    => $this->hydrate($task->fresh()),
        ]);
    }

    /* =========================================================
     |  Duplicate — super admin only
     * ========================================================= */

    public function duplicate(Task $task)
    {
        $admin = auth('admin')->user();

        if (!$admin->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Only a super admin can duplicate tasks.'], 403);
        }

        $copy = $task->replicate(['status', 'completed_at']);   // keeps the deal / lead / contact link
        $copy->task_name    = Str::limit($task->task_name, 240, '') . ' (Copy)';
        $copy->status       = 'pending';
        $copy->completed_at = null;
        $copy->assigned_by  = $admin->id;
        $copy->save();

        foreach ($task->checklistItems as $item) {
            $copy->checklistItems()->create([
                'title'      => $item->title,
                'sort_order' => $item->sort_order,
            ]);
        }

        $this->log($copy, $admin, 'created', "{$admin->name} duplicated this task from \"{$task->task_name}\".");

        if ($copy->assignee && $copy->assignee->id !== $admin->id) {
            $copy->assignee->notify(new TaskAssignedNotification($copy));
        }

        return response()->json([
            'success' => true,
            'message' => 'Task duplicated.',
            'task'    => $this->hydrate($copy),
        ]);
    }

    /* =========================================================
     |  Show single task detail (comments/attachments/activity/checklist)
     * ========================================================= */

    public function show(Task $task)
    {
        $admin = auth('admin')->user();

        if (!$task->canBeUpdatedBy($admin)) {
            return response()->json(['success' => false, 'message' => 'You do not have access to this task.'], 403);
        }

        $task->load(array_merge([
            'assignee:id,name',
            'assigner:id,name',
            'comments.author:id,name',
            'attachments.uploader:id,name',
            'activityLogs.admin:id,name',
            'checklistItems',
        ], Task::LINK_RELATIONS));

        return response()->json(['success' => true, 'task' => $task]);
    }

    /* =========================================================
     |  Related-record lookup + "tasks of this record"
     * ========================================================= */

    /**
     * GET ?type=deal|lead|contact&q=...   or   ?type=deal&id=12
     * Feeds the record picker of the draggable task window. Rows: {type, id, title, sub, company}
     */
    public function lookup(Request $request)
    {
        $admin = auth('admin')->user();
        $type  = $request->query('type');
        $id    = $request->query('id');
        $q     = trim((string) $request->query('q', ''));
        $like  = '%' . addcslashes($q, '%_\\') . '%';

        if ($type === 'deal' && class_exists(Deal::class)) {
            $query = $this->tenantRecords(Deal::class, $admin)->with('company:id,name')->latest('id');
            if ($id) {
                $query->whereKey($id);
            } elseif ($q !== '') {
                $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhereHas('company', fn ($c) => $c->where('name', 'like', $like)));
            }
            $items = $query->limit(8)->get()->map(fn ($d) => [
                'type'    => 'deal',
                'id'      => $d->id,
                'title'   => $d->name,
                'sub'     => (Deal::STAGES[$d->stage]['label'] ?? ucfirst($d->stage)) . ' · ₹' . number_format((float) $d->amount),
                'company' => $d->company?->name,
            ]);
        } elseif ($type === 'lead') {
            $query = $this->tenantRecords(Lead::class, $admin)->with('company:id,name')->latest('id');
            if ($id) {
                $query->whereKey($id);
            } elseif ($q !== '') {
                $query->where(fn ($w) => $w->where('customer_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('company_name', 'like', $like));
            }
            $items = $query->limit(8)->get()->map(fn ($l) => [
                'type'    => 'lead',
                'id'      => $l->id,
                'title'   => $l->customer_name,
                'sub'     => implode(' · ', array_filter([ucfirst((string) $l->lead_type), $l->phone])),
                'company' => $l->company?->name ?? $l->company_name,
            ]);
        } elseif ($type === 'contact') {
            $query = $this->tenantRecords(Contact::class, $admin)->with('company:id,name')->latest('id');
            if ($id) {
                $query->whereKey($id);
            } elseif ($q !== '') {
                $query->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            }
            $items = $query->limit(8)->get()->map(fn ($c) => [
                'type'    => 'contact',
                'id'      => $c->id,
                'title'   => $c->name,
                'sub'     => implode(' · ', array_filter([$c->email, $c->phone])),
                'company' => $c->company?->name,
            ]);
        } else {
            return response()->json(['success' => false, 'message' => 'Unknown record type.'], 422);
        }

        return response()->json(['success' => true, 'items' => $items->values()]);
    }

    /** Tasks of one deal / lead / contact / company — for a "Tasks" panel on those pages. */
    public function forRecord($type, $id)
    {
        $column = ['deal' => 'deal_id', 'lead' => 'lead_id', 'contact' => 'contact_id', 'company' => 'company_id'][$type] ?? null;
        abort_unless($column, 404);

        return response()->json([
            'success' => true,
            'tasks'   => $this->taskQuery(auth('admin')->user())->where($column, $id)->latest('id')->get(),
        ]);
    }

    /* =========================================================
     |  Status change — assignee (their own task) OR super admin
     * ========================================================= */

    public function updateStatus(Request $request, Task $task)
    {
        $admin = auth('admin')->user();

        if (!$task->canBeUpdatedBy($admin)) {
            return response()->json(['success' => false, 'message' => 'You can only update tasks assigned to you.'], 403);
        }

        $data = $request->validate([
            'status' => 'required|in:' . implode(',', self::STATUSES),
        ]);

        if ($task->status !== $data['status']) {
            $this->applyStatus($task, $admin, $data['status']);
        }

        $label = $this->statusLabel($task->status);

        return response()->json([
            'success' => true,
            'message' => "Status updated to {$label}.",
            'task'    => $this->hydrate($task->fresh()),
        ]);
    }

    /* =========================================================
     |  Bulk status — every task the admin is allowed to update
     * ========================================================= */

    public function bulkStatus(Request $request)
    {
        $admin = auth('admin')->user();

        $data = $request->validate([
            'ids'    => 'required|array|min:1',
            'ids.*'  => 'integer',
            'status' => 'required|in:' . implode(',', self::STATUSES),
        ]);

        $tasks   = Task::visibleTo($admin)->whereIn('id', $data['ids'])->get();
        $changed = 0;

        foreach ($tasks as $task) {
            if ($task->status === $data['status']) {
                continue;
            }
            $this->applyStatus($task, $admin, $data['status']);
            $changed++;
        }

        return response()->json([
            'success' => true,
            'message' => "{$changed} task(s) moved to " . $this->statusLabel($data['status']) . '.',
            'tasks'   => $this->taskQuery($admin)->whereIn('id', $data['ids'])->get(),
        ]);
    }

    /* =========================================================
     |  Bulk reassign — super admin only
     * ========================================================= */

    public function bulkAssign(Request $request)
    {
        $admin = auth('admin')->user();

        if (!$admin->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Only a super admin can reassign tasks.'], 403);
        }

        $data = $request->validate([
            'ids'         => 'required|array|min:1',
            'ids.*'       => 'integer',
            'assigned_to' => ['required', $this->assigneeRule($admin)],
        ]);

        $assignee = Admin::withoutGlobalScopes()->where('tenant_id', $admin->tenant_id)->findOrFail($data['assigned_to']);
        $changed  = 0;

        foreach (Task::visibleTo($admin)->whereIn('id', $data['ids'])->get() as $task) {
            if ((int) $task->assigned_to === (int) $assignee->id) {
                continue;
            }

            $task->update(['assigned_to' => $assignee->id]);
            $this->log($task, $admin, 'assigned', "{$admin->name} reassigned this task to {$assignee->name}.");

            if ($assignee->id !== $admin->id) {
                $assignee->notify(new TaskAssignedNotification($task));
            }
            $changed++;
        }

        return response()->json([
            'success' => true,
            'message' => "{$changed} task(s) assigned to {$assignee->name}.",
            'tasks'   => $this->taskQuery($admin)->whereIn('id', $data['ids'])->get(),
        ]);
    }

    /* =========================================================
     |  Delete — super admin only
     * ========================================================= */

    public function destroy(Task $task)
    {
        $admin = auth('admin')->user();

        if (!$admin->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Only a super admin can delete tasks.'], 403);
        }

        foreach ($task->attachments as $attachment) {
            Storage::disk('public')->delete($attachment->file_path);
        }

        $task->delete();

        return response()->json(['success' => true, 'message' => 'Task deleted.']);
    }

    public function bulkDestroy(Request $request)
    {
        $admin = auth('admin')->user();

        if (!$admin->isSuperAdmin()) {
            return response()->json(['success' => false, 'message' => 'Only a super admin can delete tasks.'], 403);
        }

        $ids = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer',
        ])['ids'];

        $tasks = Task::visibleTo($admin)->whereIn('id', $ids)->get();

        foreach ($tasks as $task) {
            foreach ($task->attachments as $attachment) {
                Storage::disk('public')->delete($attachment->file_path);
            }
            $task->delete();
        }

        return response()->json(['success' => true, 'message' => $tasks->count() . ' task(s) deleted.']);
    }

    /* =========================================================
     |  Comments — assignee or assigner (super admin) of that task
     * ========================================================= */

    public function storeComment(Request $request)
    {
        $admin = auth('admin')->user();

        $data = $request->validate([
            'task_id' => 'required|integer',
            'comment' => 'required|string|max:5000',
        ]);

        $task = Task::inTenant($admin->tenant_id)->findOrFail($data['task_id']);

        if (!$task->canBeUpdatedBy($admin)) {
            return response()->json(['success' => false, 'message' => 'You cannot comment on this task.'], 403);
        }

        $comment = $task->comments()->create([
            'admin_id' => $admin->id,
            'comment'  => $data['comment'],
        ]);

        $this->log($task, $admin, 'commented', "{$admin->name} added a comment.");

        $recipient = (int) $admin->id === (int) $task->assigned_to ? $task->assigner : $task->assignee;
        if ($recipient && $recipient->id !== $admin->id) {
            $recipient->notify(new TaskCommentedNotification($task, $admin, $data['comment']));
        }

        return response()->json([
            'success' => true,
            'message' => 'Comment added.',
            'comment' => $comment->load('author:id,name'),
        ]);
    }

    /* =========================================================
     |  Checklist (sub-tasks)
     * ========================================================= */

    public function storeChecklistItem(Request $request)
    {
        $admin = auth('admin')->user();

        $data = $request->validate([
            'task_id' => 'required|integer',
            'title'   => 'required|string|max:255',
        ]);

        $task = Task::inTenant($admin->tenant_id)->findOrFail($data['task_id']);

        if (!$task->canBeUpdatedBy($admin)) {
            return response()->json(['success' => false, 'message' => 'You cannot edit this task.'], 403);
        }

        // Query the table directly: going through the relation would add its
        // ORDER BY to the aggregate, which MySQL (ONLY_FULL_GROUP_BY) rejects.
        $next = (int) TaskChecklistItem::where('task_id', $task->id)->max('sort_order') + 1;

        $item = $task->checklistItems()->create([
            'title'      => trim($data['title']),
            'sort_order' => $next,
        ]);

        $this->log($task, $admin, 'checklist_added', "{$admin->name} added checklist item \"{$item->title}\".");

        return response()->json(['success' => true, 'item' => $item]);
    }

    public function toggleChecklistItem(Request $request, TaskChecklistItem $item)
    {
        $admin = auth('admin')->user();
        $task  = $item->task;

        if (!$task->canBeUpdatedBy($admin)) {
            return response()->json(['success' => false, 'message' => 'You cannot edit this task.'], 403);
        }

        $done = (bool) $request->validate(['is_done' => 'required|boolean'])['is_done'];

        $item->update([
            'is_done'      => $done,
            'completed_at' => $done ? now() : null,
        ]);

        if ($done) {
            $this->log($task, $admin, 'checklist_completed', "{$admin->name} completed \"{$item->title}\".");
        }

        return response()->json(['success' => true, 'item' => $item]);
    }

    public function destroyChecklistItem(TaskChecklistItem $item)
    {
        $admin = auth('admin')->user();
        $task  = $item->task;

        if (!$task->canBeUpdatedBy($admin)) {
            return response()->json(['success' => false, 'message' => 'You cannot edit this task.'], 403);
        }

        $item->delete();

        return response()->json(['success' => true]);
    }

    /* =========================================================
     |  Attachments
     * ========================================================= */

    public function storeAttachment(Request $request)
    {
        $admin = auth('admin')->user();

        $data = $request->validate([
            'task_id' => 'required|integer',
            'file'    => 'required|file|max:10240', // 10MB
        ]);

        $task = Task::inTenant($admin->tenant_id)->findOrFail($data['task_id']);

        if (!$task->canBeUpdatedBy($admin)) {
            return response()->json(['success' => false, 'message' => 'You cannot upload files to this task.'], 403);
        }

        $file = $request->file('file');
        $path = $file->store("task-attachments/{$task->id}", 'public');

        $attachment = $task->attachments()->create([
            'admin_id'      => $admin->id,
            'original_name' => $file->getClientOriginalName(),
            'file_path'     => $path,
            'file_size'     => $file->getSize(),
            'mime_type'     => $file->getClientMimeType(),
        ]);

        $this->log($task, $admin, 'attachment_added', "{$admin->name} attached \"{$attachment->original_name}\".");

        return response()->json([
            'success'    => true,
            'message'    => 'File attached.',
            'attachment' => $attachment->load('uploader:id,name'),
        ]);
    }

    public function destroyAttachment(\App\Models\TaskAttachment $attachment)
    {
        $admin = auth('admin')->user();
        $task = $attachment->task;

        // a file of another company's task is simply not there for this admin
        abort_unless($task && $task->belongsToTenantOf($admin), 404);

        if (!$admin->isSuperAdmin() && (int) $attachment->admin_id !== (int) $admin->id) {
            return response()->json(['success' => false, 'message' => 'You can only remove files you uploaded.'], 403);
        }

        Storage::disk('public')->delete($attachment->file_path);
        $this->log($task, $admin, 'attachment_removed', "{$admin->name} removed \"{$attachment->original_name}\".");
        $attachment->delete();

        return response()->json(['success' => true, 'message' => 'Attachment removed.']);
    }

    /* =========================================================
     |  Bell notifications
     * ========================================================= */

    public function notificationsCheck(Request $request)
    {
        $admin = auth('admin')->user();

        $unread = $admin->unreadNotifications()->take(15)->get();

        return response()->json([
            'success' => true,
            'count'   => $admin->unreadNotifications()->count(),
            'notifications' => $unread->map(fn($n) => [
                'id'         => $n->id,
                'task_id'    => $n->data['task_id'] ?? null,
                'message'    => $n->data['message'] ?? '',
                'created_at' => $n->created_at->diffForHumans(),
            ]),
        ]);
    }

    public function notificationsMarkRead(Request $request)
    {
        $admin = auth('admin')->user();
        $id = $request->input('id');

        if ($id) {
            $admin->unreadNotifications()->where('id', $id)->first()?->markAsRead();
        } else {
            $admin->unreadNotifications->markAsRead();
        }

        return response()->json(['success' => true]);
    }

    /* =========================================================
     |  Helpers
     * ========================================================= */

    /** Base query used by every endpoint that returns task rows. */
    private function taskQuery(Admin $admin)
    {
        return Task::query()
            ->visibleTo($admin)
            ->with(array_merge(['assignee:id,name', 'assigner:id,name'], Task::LINK_RELATIONS))
            ->withCount($this->countRelations());
    }

    /** Re-load relations + counts on a single task so the UI row is complete. */
    private function hydrate(Task $task): Task
    {
        return $task
            ->load(array_merge(['assignee:id,name', 'assigner:id,name'], Task::LINK_RELATIONS))
            ->loadCount($this->countRelations());
    }

    private function countRelations(): array
    {
        return [
            'comments',
            'attachments',
            'checklistItems',
            'checklistItems as checklist_done_count' => fn($q) => $q->where('is_done', true),
        ];
    }

    /**
     * deal / lead / contact  ->  the four link columns. The company is derived, so a task made from a
     * deal still shows up under that deal's company. Unknown / not-visible records give a 404.
     */
    private function resolveLinks(Admin $admin, ?string $type, $id): array
    {
        $links = ['deal_id' => null, 'lead_id' => null, 'contact_id' => null, 'company_id' => null];

        if (!$type || !$id) {
            return $links;
        }

        if ($type === 'deal') {
            $deal  = $this->tenantRecords(Deal::class, $admin)->findOrFail($id);
            $links = ['deal_id' => $deal->id, 'lead_id' => null, 'contact_id' => null, 'company_id' => $deal->company_id];
        } elseif ($type === 'lead') {
            $lead  = $this->tenantRecords(Lead::class, $admin)->findOrFail($id);
            $links = ['deal_id' => null, 'lead_id' => $lead->id, 'contact_id' => $lead->contact_id, 'company_id' => $lead->company_id];
        } else {
            $contact = $this->tenantRecords(Contact::class, $admin)->findOrFail($id);
            $links   = ['deal_id' => null, 'lead_id' => null, 'contact_id' => $contact->id, 'company_id' => $contact->company_id];
        }

        return $links;
    }

    /**
     * The "visibleTo" query of a deal / lead / contact, narrowed to the admin's company: by tenant_id when the
     * table has one, otherwise by the admin who created the row. A table with neither shows nothing
     * (and says so in the log) rather than records of other companies.
     */
    private function tenantRecords(string $modelClass, Admin $admin)
    {
        $query = $modelClass::visibleTo($admin);
        $table = (new $modelClass)->getTable();

        if (! $admin->tenant_id) {
            return $query->whereRaw('1 = 0');
        }

        if (Schema::hasColumn($table, 'tenant_id')) {
            return $query->where($table . '.tenant_id', $admin->tenant_id);
        }

        if (Schema::hasColumn($table, 'created_by')) {
            return $query->whereIn($table . '.created_by', function ($sub) use ($admin) {
                $sub->select('id')->from('admins')->where('tenant_id', $admin->tenant_id);
            });
        }

        Log::warning("Task record picker hid {$modelClass}: table '{$table}' has no tenant_id or created_by column to scope by.");

        return $query->whereRaw('1 = 0');
    }

    /** The assignee must be an admin of the signed-in admin's own company. */
    private function assigneeRule(Admin $admin)
    {
        return Rule::exists('admins', 'id')->where('tenant_id', $admin->tenant_id ?: 0);
    }

    /** "deal "Sharma Traders — 50 units"" — used in the activity log. */
    private function linkLabel(Task $task): string
    {
        $task->loadMissing(Task::LINK_RELATIONS);

        if ($task->deal)    return 'deal "' . $task->deal->name . '"';
        if ($task->lead)    return 'lead "' . $task->lead->customer_name . '"';
        if ($task->contact) return 'contact "' . $task->contact->name . '"';
        if ($task->company) return 'company "' . $task->company->name . '"';

        return 'a record';
    }

    private function applyStatus(Task $task, Admin $admin, string $status): void
    {
        $task->status       = $status;
        $task->completed_at = $status === 'completed' ? now() : null;
        $task->save();

        $this->log($task, $admin, 'status_changed', "{$admin->name} changed the status to " . $this->statusLabel($status) . '.');

        // Notify whoever isn't the one making the change.
        $recipient = (int) $admin->id === (int) $task->assigned_to ? $task->assigner : $task->assignee;
        if ($recipient && $recipient->id !== $admin->id) {
            $recipient->notify(new TaskStatusUpdatedNotification($task, $admin));
        }
    }

    private function statusLabel(string $status): string
    {
        return ucwords(str_replace('_', ' ', $status));
    }

    private function log(Task $task, Admin $admin, string $action, string $description): void
    {
        TaskActivityLog::create([
            'task_id'     => $task->id,
            'admin_id'    => $admin->id,
            'action'      => $action,
            'description' => $description,
        ]);
    }
}