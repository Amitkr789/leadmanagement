<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\Contact;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\LeadReminder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

/**
 * Notes & follow-ups for ANY record (lead / contact / company / deal).
 *
 *   GET    /admin/activities?subject_type=deal&subject_id=7&related=1   list (+ rolled-up related records)
 *   GET    /admin/activities/context?subject_type=…&subject_id=…        subject + related records (for the "For" picker)
 *   POST   /admin/activities                                            create note / follow-up
 *   PATCH  /admin/activities/{id}                                       snooze / reschedule
 *   POST   /admin/activities/{id}/status                                completed | silent | scheduled | missed
 *   DELETE /admin/activities/{id}
 */
class ActivityController extends Controller
{
    private const RELATED_LIMIT = 12;
    private const LIST_LIMIT    = 300;

    private function admin(): Admin
    {
        return Auth::guard('admin')->user();
    }

    private function fail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }

    private function subjectRules(): array
    {
        return [
            'subject_type' => 'required|in:' . implode(',', array_keys(LeadReminder::SUBJECTS)),
            'subject_id'   => 'required|integer',
        ];
    }

    /* ============================================================ record graph ====
       Which records' notes should show up on a given record's page.
         lead    -> its contact, company and the deals that contact is on
         contact -> its leads, company and deals
         company -> its contacts, leads and deals
         deal    -> its contacts, company, the lead it came from and those contacts' leads            */

    /** @return array<string,int[]> subject_type => ids (always includes the record itself) */
    private function relatedIds(string $type, Model $s): array
    {
        $ids = [$type => [(int) $s->getKey()]];
        $add = function (string $t, $list) use (&$ids) {
            foreach (collect($list)->all() as $v) {
                if ($v) {
                    $ids[$t][] = (int) $v;
                }
            }
        };

        switch ($type) {
            case 'lead':
                $add('contact', $s->contact_id);
                $add('company', $s->company_id);
                if ($s->contact_id) {
                    $add('deal', DB::table('deal_contact')->where('contact_id', $s->contact_id)->pluck('deal_id'));
                }
                break;

            case 'contact':
                $add('company', $s->company_id);
                $add('lead', Lead::where('contact_id', $s->id)->pluck('id'));
                $add('deal', DB::table('deal_contact')->where('contact_id', $s->id)->pluck('deal_id'));
                break;

            case 'company':
                $add('contact', Contact::where('company_id', $s->id)->pluck('id'));
                $add('lead', Lead::where('company_id', $s->id)->pluck('id'));
                $add('deal', Deal::where('company_id', $s->id)->pluck('id'));
                break;

            case 'deal':
                $contactIds = DB::table('deal_contact')->where('deal_id', $s->id)->pluck('contact_id');
                $add('contact', $contactIds);
                $add('company', $s->company_id);
                $add('lead', $s->lead_id);
                if ($contactIds->isNotEmpty()) {
                    $add('lead', Lead::whereIn('contact_id', $contactIds)->pluck('id'));
                }
                break;
        }

        return array_map(fn ($a) => array_values(array_unique($a)), $ids);
    }

    /** The records (other than the subject itself) the admin may attach a note to — feeds the "For" dropdown. */
    private function relatedMeta(array $ids, string $type, Model $self, Admin $admin): array
    {
        $out = [];

        foreach (LeadReminder::SUBJECTS as $t => $class) {
            $list = $ids[$t] ?? [];
            if ($t === $type) {
                $list = array_diff($list, [(int) $self->getKey()]);
            }
            if (! $list) {
                continue;
            }

            $class::visibleTo($admin)->whereKey(array_values($list))->limit(self::RELATED_LIMIT)->get()
                ->each(function (Model $m) use (&$out, $t) {
                    $out[] = LeadReminder::subjectMeta($t, $m);
                });
        }

        return $out;
    }

    private function query(array $ids, Admin $admin)
    {
        return LeadReminder::query()
            ->visibleTo($admin)
            ->onVisibleSubjects($admin)
            ->where(function ($w) use ($ids) {
                foreach ($ids as $t => $list) {
                    if ($list) {
                        $w->orWhere(fn ($x) => $x->where('subject_type', $t)->whereIn('subject_id', $list));
                    }
                }
            });
    }

    private function present(LeadReminder $r): array
    {
        return [
            'id'               => $r->id,
            'type'             => $r->type ?: 'reminder',
            'note'             => $r->note,
            'reminder_date'    => $r->reminder_date?->format('Y-m-d'),
            'reminder_time'    => $r->reminder_time ? substr((string) $r->reminder_time, 0, 5) : null,
            'appointment_type' => $r->appointment_type,
            'status'           => $r->status ?: 'scheduled',
            'created_at'       => $r->created_at?->toIso8601String(),
            'created_by'       => $r->creator ? ['id' => $r->creator->id, 'name' => $r->creator->name] : null,
            'subject'          => $r->subject ? LeadReminder::subjectMeta((string) $r->subject_type, $r->subject) : null,
        ];
    }

    private function findAccessible($id, Admin $admin): LeadReminder
    {
        return LeadReminder::visibleTo($admin)->onVisibleSubjects($admin)->findOrFail($id);
    }

    private function hasReadColumn(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('lead_reminders', 'read_at');
    }

    /* ================================================================ endpoints ==== */

    public function index(Request $request): JsonResponse
    {
        $admin = $this->admin();

        $v = Validator::make($request->all(), $this->subjectRules() + ['related' => 'nullable|boolean', 'limit' => 'nullable|integer|min:1|max:500']);
        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }

        $type    = $request->input('subject_type');
        $subject = LeadReminder::resolveSubject($type, (int) $request->input('subject_id'), $admin);

        $graph = $this->relatedIds($type, $subject);
        $ids   = $request->boolean('related', true) ? $graph : [$type => $graph[$type]];

        $rows = $this->query($ids, $admin)
            ->with(['subject', 'creator:id,name'])
            ->orderByDesc('id')
            ->limit((int) $request->input('limit', self::LIST_LIMIT))
            ->get();

        return response()->json([
            'success'    => true,
            'subject'    => LeadReminder::subjectMeta($type, $subject),
            'related'    => $this->relatedMeta($graph, $type, $subject, $admin),
            'activities' => $rows->map(fn (LeadReminder $r) => $this->present($r))->values(),
        ]);
    }

    public function context(Request $request): JsonResponse
    {
        $admin = $this->admin();

        $v = Validator::make($request->all(), $this->subjectRules());
        if ($v->fails()) {
            return $this->fail($v->errors()->first());
        }

        $type    = $request->input('subject_type');
        $subject = LeadReminder::resolveSubject($type, (int) $request->input('subject_id'), $admin);

        return response()->json([
            'success' => true,
            'subject' => LeadReminder::subjectMeta($type, $subject),
            'related' => $this->relatedMeta($this->relatedIds($type, $subject), $type, $subject, $admin),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $admin = $this->admin();

        $v = Validator::make($request->all(), $this->subjectRules() + [
            'type'             => 'nullable|in:reminder,note',
            'note'             => 'required|string|max:1000',
            'reminder_date'    => 'nullable|date',
            'reminder_time'    => 'nullable|date_format:H:i',
            'appointment_type' => 'nullable|in:whatsapp,meeting',
        ]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'errors' => $v->errors(), 'message' => $v->errors()->first()], 422);
        }

        $type    = $request->input('subject_type');
        $subject = LeadReminder::resolveSubject($type, (int) $request->input('subject_id'), $admin);
        $kind    = $request->input('type', 'reminder') === 'note' ? 'note' : 'reminder';

        $r = LeadReminder::create([
            'lead_id'          => $type === 'lead' ? $subject->id : null,
            'subject_type'     => $type,
            'subject_id'       => $subject->getKey(),
            'type'             => $kind,
            'note'             => $request->input('note'),
            'reminder_date'    => $request->input('reminder_date'),
            'reminder_time'    => $request->input('reminder_time'),
            'appointment_type' => $kind === 'note' ? null : $request->input('appointment_type'),
            'created_by'       => $admin->id,
        ]);

        $r->load(['subject', 'creator:id,name']);

        return response()->json([
            'success'  => true,
            'message'  => $kind === 'note' ? 'Note added.' : 'Follow-up scheduled.',
            'activity' => $this->present($r),
        ]);
    }

    /** Snooze / reschedule. Reopens the follow-up as "scheduled". */
    public function update(Request $request, $id): JsonResponse
    {
        $admin = $this->admin();

        $v = Validator::make($request->all(), [
            'note'             => 'sometimes|required|string|max:1000',
            'reminder_date'    => 'required|date',
            'reminder_time'    => 'nullable|date_format:H:i',
            'appointment_type' => 'sometimes|nullable|in:whatsapp,meeting',
        ]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'errors' => $v->errors(), 'message' => $v->errors()->first()], 422);
        }

        $r = $this->findAccessible($id, $admin);

        if (($r->type ?: 'reminder') === 'note') {
            return $this->fail('A note has no date to change.');
        }

        foreach ($v->validated() as $key => $value) {
            $r->{$key} = $value;
        }
        $r->status = 'scheduled';
        if ($this->hasReadColumn()) {
            $r->read_at = null;   // a rescheduled follow-up must alert again
        }
        $r->save();
        $r->load(['subject', 'creator:id,name']);

        return response()->json(['success' => true, 'message' => 'Follow-up rescheduled.', 'activity' => $this->present($r)]);
    }

    public function status(Request $request, $id): JsonResponse
    {
        $status = $request->input('status', 'completed');
        if (! in_array($status, ['scheduled', 'missed', 'silent', 'completed'], true)) {
            return $this->fail('Invalid status.');
        }

        $r = $this->findAccessible($id, $this->admin());
        $r->status = $status;
        $r->save();

        return response()->json(['success' => true]);
    }

    public function destroy($id): JsonResponse
    {
        $this->findAccessible($id, $this->admin())->delete();

        return response()->json(['success' => true]);
    }
}