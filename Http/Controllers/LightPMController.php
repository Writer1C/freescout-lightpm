<?php

namespace Modules\LightPM\Http\Controllers;

use App\Conversation;
use App\Mailbox;
use App\Thread;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\LightPM\Providers\LightPMServiceProvider;

if (!class_exists(\Modules\LightPM\Http\Controllers\LightPMController::class)) {
class LightPMController extends Controller
{
    private function isAdmin(): bool
    {
        $u = auth()->user();
        return $u && ($u->role == User::ROLE_ADMIN);
    }

    private function userDisplayName($user): string
    {
        if (!$user) {
            return '—';
        }
        return trim((string)($user->first_name ?? '') . ' ' . (string)($user->last_name ?? '')) ?: (string)($user->email ?? 'User #' . $user->id);
    }

    private function tagSubmitted(): string
    {
        return (string)__('lightpm::messages.tag_submitted');
    }

    private function tagOverdue(): string
    {
        return (string)__('lightpm::messages.tag_overdue');
    }

    private function postSystemNote(Conversation $conversation, string $htmlBody, int $userId): void
    {
        $thread = new Thread();
        $thread->conversation_id    = $conversation->id;
        $thread->user_id            = $userId;
        $thread->created_by_user_id = $userId;
        $thread->type               = Thread::TYPE_NOTE;
        $thread->status             = $conversation->status;
        $thread->state              = Thread::STATE_PUBLISHED;
        $thread->body               = $htmlBody;
        $thread->source_via         = Thread::PERSON_USER;
        $thread->source_type        = Thread::SOURCE_TYPE_WEB;
        $thread->save();
    }

    private function setConversationStatus(Conversation $conversation, int $status): void
    {
        $conversation->status = $status;
        $conversation->save();
        try {
            if (method_exists($conversation, 'updateFoldersCounters')) {
                $conversation->updateFoldersCounters();
            }
        } catch (\Throwable $e) {
            // Optional counter refresh
        }
    }

    private function attachTag(int $conversationId, string $tagName, int $color = 4): void
    {
        try {
            if (!Schema::hasTable('tags') || !Schema::hasTable('conversation_tag')) {
                return;
            }
            $tag = DB::table('tags')->where('name', $tagName)->first();
            if (!$tag) {
                $now = date('Y-m-d H:i:s');
                $tagId = DB::table('tags')->insertGetId([
                    'name'       => $tagName,
                    'color'      => $color,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $tagId = (int)$tag->id;
            }
            $exists = DB::table('conversation_tag')
                ->where('conversation_id', $conversationId)
                ->where('tag_id', $tagId)
                ->exists();
            if (!$exists) {
                DB::table('conversation_tag')->insert([
                    'conversation_id' => $conversationId,
                    'tag_id'          => $tagId,
                ]);
            }
        } catch (\Throwable $e) {
            // Ignore if Tags module is not installed
        }
    }

    private function detachTag(int $conversationId, string $tagName): void
    {
        try {
            if (!Schema::hasTable('tags') || !Schema::hasTable('conversation_tag')) {
                return;
            }
            $tag = DB::table('tags')->where('name', $tagName)->first();
            if ($tag) {
                DB::table('conversation_tag')
                    ->where('conversation_id', $conversationId)
                    ->where('tag_id', (int)$tag->id)
                    ->delete();
            }
        } catch (\Throwable $e) {
            // Ignore
        }
    }

    private function logEvent(int $convId, int $actorId, string $type, $oldVal = null, $newVal = null, $comment = null): void
    {
        DB::table('lightpm_events')->insert([
            'conversation_id' => $convId,
            'actor_user_id'   => $actorId,
            'event_type'      => $type,
            'old_value'       => $oldVal !== null ? mb_substr((string)$oldVal, 0, 255) : null,
            'new_value'       => $newVal !== null ? mb_substr((string)$newVal, 0, 255) : null,
            'comment'         => $comment !== null ? (string)$comment : null,
            'created_at'      => date('Y-m-d H:i:s'),
        ]);
    }

    // -----------------------------------------------------------------
    // Dashboard: Projects (Portfolios) + Task Registry + Admin Settings
    // -----------------------------------------------------------------
    public function dashboard(Request $request)
    {
        $user = auth()->user();
        $isAdmin = $this->isAdmin();
        $tab = (string)$request->input('tab', 'tasks');
        if (!in_array($tab, ['tasks', 'projects', 'settings'], true)) {
            $tab = 'tasks';
        }
        if ($tab === 'settings' && !$isAdmin) {
            $tab = 'tasks';
        }

        $filterStatus   = (string)$request->input('status', 'open');
        $filterProject  = (string)$request->input('project_id', '');
        $filterAssignee = (string)$request->input('assignee_id', '');
        $filterScope    = (string)$request->input('scope', '');

        $projects = DB::table('lightpm_projects as p')
            ->leftJoin('users as uo', 'uo.id', '=', 'p.owner_user_id')
            ->select(
                'p.*',
                DB::raw("TRIM(CONCAT_WS(' ', uo.first_name, uo.last_name)) as owner_name"),
                DB::raw("(SELECT COUNT(*) FROM lightpm_tasks t JOIN conversations c ON c.id = t.conversation_id AND c.state = 2 WHERE t.project_id = p.id) as tasks_total"),
                DB::raw("(SELECT COUNT(*) FROM lightpm_tasks t JOIN conversations c ON c.id = t.conversation_id AND c.state = 2 WHERE t.project_id = p.id AND t.workflow_status = 'accepted') as tasks_accepted"),
                DB::raw("(SELECT COUNT(*) FROM lightpm_tasks t JOIN conversations c ON c.id = t.conversation_id AND c.state = 2 WHERE t.project_id = p.id AND t.workflow_status = 'submitted') as tasks_submitted"),
                DB::raw("(SELECT COUNT(*) FROM lightpm_tasks t JOIN conversations c ON c.id = t.conversation_id AND c.state = 2 WHERE t.project_id = p.id AND t.workflow_status != 'accepted' AND t.due_date IS NOT NULL AND t.due_date < CURDATE()) as tasks_overdue")
            )
            ->orderByRaw("FIELD(p.status, 'active', 'on_hold', 'completed', 'archived')")
            ->orderBy('p.name')
            ->get();

        $tasksQuery = DB::table('lightpm_tasks as t')
            ->join('conversations as c', 'c.id', '=', 't.conversation_id')
            ->leftJoin('lightpm_projects as p', 'p.id', '=', 't.project_id')
            ->leftJoin('users as uc', 'uc.id', '=', 't.creator_user_id')
            ->leftJoin('users as ua', 'ua.id', '=', 'c.user_id')
            ->where('c.state', Conversation::STATE_PUBLISHED)
            ->select(
                't.*',
                'c.number as ticket_number',
                'c.subject',
                'c.status as freescout_status',
                'c.user_id as assignee_user_id',
                'c.mailbox_id',
                'p.name as project_name',
                'p.code as project_code',
                'p.color as project_color',
                DB::raw("TRIM(CONCAT_WS(' ', uc.first_name, uc.last_name)) as creator_name"),
                DB::raw("TRIM(CONCAT_WS(' ', ua.first_name, ua.last_name)) as assignee_name"),
                DB::raw("(SELECT COUNT(*) FROM lightpm_subtasks s WHERE s.conversation_id = t.conversation_id) as subtasks_total"),
                DB::raw("(SELECT COUNT(*) FROM lightpm_subtasks s WHERE s.conversation_id = t.conversation_id AND s.is_done = 1) as subtasks_done")
            );

        $hasMa = LightPMServiceProvider::hasMultiAssignTable();
        $uid = (int)$user->id;
        $allowedMailboxIds = [];
        if (!$isAdmin) {
            $allowedMailboxIds = DB::table('mailbox_user')
                ->where('user_id', $uid)
                ->pluck('mailbox_id')
                ->map(function ($v) { return (int)$v; })
                ->all();
        }

        $applyVisibility = function ($q) use ($isAdmin, $uid, $allowedMailboxIds, $hasMa) {
            if ($isAdmin) {
                return;
            }
            if (empty($allowedMailboxIds)) {
                $q->whereRaw('1 = 0');
                return;
            }
            $q->whereIn('c.mailbox_id', $allowedMailboxIds);
            $q->where(function ($vis) use ($uid, $hasMa) {
                $vis->where('c.type', '!=', Conversation::TYPE_CUSTOM)
                    ->orWhere('c.user_id', $uid)
                    ->orWhere('t.creator_user_id', $uid)
                    ->orWhereRaw("c.meta IS NOT NULL AND JSON_UNQUOTE(JSON_EXTRACT(c.meta, '$.\"internal_conversations.is_public\"')) = 'true'")
                    ->orWhereRaw("c.meta IS NOT NULL AND JSON_CONTAINS(c.meta, ?, '$.\"internal_conversations.users\"')", ['"' . $uid . '"'])
                    ->orWhereExists(function ($sub) use ($uid) {
                        $sub->select(DB::raw(1))
                            ->from('lightpm_subtasks as vs')
                            ->whereRaw('vs.conversation_id = t.conversation_id')
                            ->where('vs.assignee_user_id', $uid);
                    });
                if ($hasMa) {
                    $vis->orWhereExists(function ($sub) use ($uid) {
                        $sub->select(DB::raw(1))
                            ->from('multi_assign_conversation_user as vma')
                            ->whereRaw('vma.conversation_id = t.conversation_id')
                            ->where('vma.user_id', $uid);
                    });
                }
            });
        };

        $applyVisibility($tasksQuery);

        if ($filterStatus === 'open') {
            $tasksQuery->where('t.workflow_status', '!=', 'accepted');
        } elseif ($filterStatus === 'overdue') {
            $tasksQuery->where('t.workflow_status', '!=', 'accepted')
                ->whereNotNull('t.due_date')
                ->whereRaw('t.due_date < CURDATE()');
        } elseif (in_array($filterStatus, ['in_progress', 'submitted', 'rework', 'accepted'], true)) {
            $tasksQuery->where('t.workflow_status', $filterStatus);
        }

        if ($filterProject === 'none') {
            $tasksQuery->whereNull('t.project_id');
        } elseif ($filterProject !== '' && ctype_digit($filterProject)) {
            $tasksQuery->where('t.project_id', (int)$filterProject);
        }

        if ($filterAssignee !== '' && ctype_digit($filterAssignee)) {
            $aid = (int)$filterAssignee;
            $tasksQuery->where(function ($w) use ($aid, $hasMa) {
                $w->where('c.user_id', $aid);
                if ($hasMa) {
                    $w->orWhereExists(function ($sub) use ($aid) {
                        $sub->select(DB::raw(1))
                            ->from('multi_assign_conversation_user as ama')
                            ->whereRaw('ama.conversation_id = t.conversation_id')
                            ->where('ama.user_id', $aid);
                    });
                }
            });
        }

        if ($filterScope === 'mine') {
            $tasksQuery->where(function ($w) use ($uid, $hasMa) {
                $w->where('c.user_id', $uid)
                  ->orWhereExists(function ($sub) use ($uid) {
                      $sub->select(DB::raw(1))
                          ->from('lightpm_subtasks as s')
                          ->whereRaw('s.conversation_id = t.conversation_id')
                          ->where('s.assignee_user_id', $uid)
                          ->where('s.is_done', 0);
                  });
                if ($hasMa) {
                    $w->orWhereExists(function ($sub) use ($uid) {
                        $sub->select(DB::raw(1))
                            ->from('multi_assign_conversation_user as mma')
                            ->whereRaw('mma.conversation_id = t.conversation_id')
                            ->where('mma.user_id', $uid);
                    });
                }
            });
        } elseif ($filterScope === 'created') {
            $tasksQuery->where('t.creator_user_id', $uid);
        }

        $tasks = $tasksQuery
            ->orderByRaw("CASE WHEN t.workflow_status = 'accepted' THEN 2 ELSE 1 END ASC")
            ->orderByRaw("CASE WHEN t.due_date IS NULL THEN 1 ELSE 0 END ASC")
            ->orderBy('t.due_date', 'asc')
            ->orderBy('t.conversation_id', 'desc')
            ->limit(200)
            ->get();

        $statsQuery = DB::table('lightpm_tasks as t')
            ->join('conversations as c', 'c.id', '=', 't.conversation_id')
            ->where('c.state', Conversation::STATE_PUBLISHED);
        $applyVisibility($statsQuery);
        $stats = $statsQuery
            ->selectRaw("
                SUM(CASE WHEN t.workflow_status != 'accepted' THEN 1 ELSE 0 END) as open_cnt,
                SUM(CASE WHEN t.workflow_status != 'accepted' AND t.due_date IS NOT NULL AND t.due_date < CURDATE() THEN 1 ELSE 0 END) as overdue_cnt,
                SUM(CASE WHEN t.workflow_status = 'submitted' THEN 1 ELSE 0 END) as submitted_cnt,
                SUM(CASE WHEN t.workflow_status = 'accepted' AND t.accepted_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as accepted_7d
            ")
            ->first();

        $users = DB::table('users')
            ->where('status', User::STATUS_ACTIVE)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        $mailboxes = Mailbox::orderBy('id')->get();
        $enabledMailboxIds = LightPMServiceProvider::getEnabledMailboxIds();
        $virtualMailboxIds = LightPMServiceProvider::getVirtualMailboxIds();
        $requireDueDate    = LightPMServiceProvider::isDueDateRequired();

        $primaryMailboxId = !empty($enabledMailboxIds) ? $enabledMailboxIds[0] : ($mailboxes->first() ? (int)$mailboxes->first()->id : 1);

        return view('lightpm::dashboard', [
            'tab'               => $tab,
            'projects'          => $projects,
            'tasks'             => $tasks,
            'stats'             => $stats,
            'users'             => $users,
            'mailboxes'         => $mailboxes,
            'enabledMailboxIds' => $enabledMailboxIds,
            'virtualMailboxIds' => $virtualMailboxIds,
            'requireDueDate'    => $requireDueDate,
            'primaryMailboxId'  => $primaryMailboxId,
            'isAdmin'           => $isAdmin,
            'filterStatus'      => $filterStatus,
            'filterProject'     => $filterProject,
            'filterAssignee'    => $filterAssignee,
            'filterScope'       => $filterScope,
        ]);
    }

    // -----------------------------------------------------------------
    // Save task metadata (due_date with audited rescheduling, project_id, creator)
    // -----------------------------------------------------------------
    public function saveTask(Request $request, $id)
    {
        $conv = Conversation::find((int)$id);
        if (!$conv) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_not_found')], 404);
        }

        $user = auth()->user();
        $uid = (int)$user->id;
        $task = LightPMServiceProvider::ensureTaskRecord($conv, $uid);
        if (!$task) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_init_failed')], 500);
        }

        $isAdmin = $this->isAdmin();
        $isCreator = ($uid === (int)$task->creator_user_id);
        if (!$isAdmin && !$isCreator) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_only_creator_meta')], 403);
        }

        $newDueRaw = trim((string)$request->input('due_date', ''));
        $newDue = ($newDueRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDueRaw)) ? $newDueRaw : null;
        $reason = trim((string)$request->input('reschedule_reason', ''));

        if ($newDue === null && LightPMServiceProvider::isDueDateRequired()) {
            return response()->json([
                'status'  => 'error',
                'message' => __('lightpm::messages.err_due_required'),
            ], 422);
        }

        $oldDue = $task->due_date ?: null;
        $dueChanged = ($oldDue !== $newDue);

        if ($dueChanged && $oldDue !== null && $newDue !== null && mb_strlen($reason) < 5) {
            return response()->json([
                'status'  => 'error',
                'message' => __('lightpm::messages.err_reschedule_reason'),
            ], 422);
        }

        $projectIdRaw = trim((string)$request->input('project_id', ''));
        $newProjectId = ($projectIdRaw !== '' && ctype_digit($projectIdRaw)) ? (int)$projectIdRaw : null;
        $oldProjectId = $task->project_id ? (int)$task->project_id : null;

        $updateData = [
            'project_id' => $newProjectId,
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($isAdmin && $request->filled('creator_user_id') && ctype_digit((string)$request->input('creator_user_id'))) {
            $updateData['creator_user_id'] = (int)$request->input('creator_user_id');
        }

        if ($dueChanged) {
            $updateData['due_date'] = $newDue;
            if ($oldDue === null && $newDue !== null) {
                $updateData['original_due_date'] = $newDue;
                $this->logEvent($conv->id, $uid, 'deadline_set', null, $newDue, null);
                $fmtDue = date('d.m.Y', strtotime($newDue));
                $this->postSystemNote(
                    $conv,
                    '<div data-lightpm-note="1" style="padding:6px 10px;background:#eff6ff;border-left:3px solid #2563eb;border-radius:4px;">'
                    . '📅 <b>' . e(__('lightpm::messages.note_deadline_set')) . '</b> <b>' . e($fmtDue) . '</b></div>',
                    $uid
                );
            } elseif ($oldDue !== null) {
                $updateData['reschedule_count'] = (int)$task->reschedule_count + 1;
                $clearedTxt = (string)__('lightpm::messages.note_deadline_cleared');
                $this->logEvent($conv->id, $uid, 'deadline_changed', $oldDue, $newDue ?: $clearedTxt, $reason);
                $fmtOld = date('d.m.Y', strtotime($oldDue));
                $fmtNew = $newDue ? date('d.m.Y', strtotime($newDue)) : $clearedTxt;
                $this->postSystemNote(
                    $conv,
                    '<div data-lightpm-note="1" style="padding:6px 10px;background:#fefce8;border-left:3px solid #ca8a04;border-radius:4px;">'
                    . '📅 <b>' . e(__('lightpm::messages.note_deadline_moved')) . '</b> ' . e($fmtOld) . ' ➔ <b>' . e($fmtNew) . '</b>'
                    . ($reason !== '' ? '<br><i>' . e(__('lightpm::messages.note_reason')) . '</i> ' . e($reason) : '')
                    . '</div>',
                    $uid
                );
            }
            if ($newDue && $newDue >= date('Y-m-d')) {
                $this->detachTag($conv->id, $this->tagOverdue());
            }
        }

        if ($oldProjectId !== $newProjectId) {
            $this->logEvent($conv->id, $uid, 'project_changed', $oldProjectId, $newProjectId, null);
        }

        DB::table('lightpm_tasks')->where('conversation_id', $conv->id)->update($updateData);

        if (!empty($updateData['creator_user_id'])) {
            LightPMServiceProvider::grantInternalAccess($conv, [(int)$updateData['creator_user_id']]);
        }

        return response()->json(['status' => 'success', 'message' => __('lightpm::messages.msg_saved')]);
    }

    // -----------------------------------------------------------------
    // Submit Task for Review (Mandatory Completion Report)
    // -----------------------------------------------------------------
    public function submitTask(Request $request, $id)
    {
        $conv = Conversation::find((int)$id);
        if (!$conv) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_not_found')], 404);
        }

        $report = trim((string)$request->input('report_text', ''));
        if (mb_strlen($report) < 10) {
            return response()->json([
                'status'  => 'error',
                'message' => __('lightpm::messages.err_report_required'),
            ], 422);
        }

        $user = auth()->user();
        $uid = (int)$user->id;
        LightPMServiceProvider::ensureTaskRecord($conv, $uid);

        $now = date('Y-m-d H:i:s');
        DB::table('lightpm_tasks')->where('conversation_id', $conv->id)->update([
            'workflow_status'      => 'submitted',
            'submitted_at'         => $now,
            'submitted_by_user_id' => $uid,
            'completion_report'    => $report,
            'updated_at'           => $now,
        ]);

        $this->setConversationStatus($conv, Conversation::STATUS_PENDING);
        $this->attachTag($conv->id, $this->tagSubmitted(), 5);
        $this->logEvent($conv->id, $uid, 'submitted', null, 'submitted', $report);

        $actorName = $this->userDisplayName($user);
        $this->postSystemNote(
            $conv,
            '<div data-lightpm-note="1" style="padding:8px 12px;background:#fefce8;border-left:4px solid #f59e0b;border-radius:4px;">'
            . '📤 <b>' . e(__('lightpm::messages.note_submitted')) . '</b> (' . e($actorName) . ')<br>'
            . '<div style="margin-top:4px;white-space:pre-line;">' . e($report) . '</div>'
            . '</div>',
            $uid
        );

        return response()->json(['status' => 'success', 'message' => __('lightpm::messages.msg_submitted_ok')]);
    }

    // -----------------------------------------------------------------
    // Accept & Close Task (STRICT: Creator or Admin ONLY!)
    // -----------------------------------------------------------------
    public function acceptTask(Request $request, $id)
    {
        $conv = Conversation::find((int)$id);
        if (!$conv) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_not_found')], 404);
        }

        $user = auth()->user();
        $uid = (int)$user->id;
        $task = LightPMServiceProvider::ensureTaskRecord($conv, $uid);
        if (!$task) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_not_found')], 404);
        }

        if (!$this->isAdmin() && $uid !== (int)$task->creator_user_id) {
            return response()->json([
                'status'  => 'error',
                'message' => __('lightpm::messages.err_only_creator_acc'),
            ], 403);
        }

        $comment = trim((string)$request->input('comment', ''));
        $now = date('Y-m-d H:i:s');
        $today = date('Y-m-d');
        $onTime = null;
        if (!empty($task->due_date)) {
            $onTime = ($today <= $task->due_date) ? 1 : 0;
        }

        DB::table('lightpm_tasks')->where('conversation_id', $conv->id)->update([
            'workflow_status'     => 'accepted',
            'accepted_at'         => $now,
            'accepted_by_user_id' => $uid,
            'completed_on_time'   => $onTime,
            'updated_at'          => $now,
        ]);

        $this->setConversationStatus($conv, Conversation::STATUS_CLOSED);
        $this->detachTag($conv->id, $this->tagSubmitted());
        $this->detachTag($conv->id, $this->tagOverdue());
        $this->logEvent($conv->id, $uid, 'accepted', $task->workflow_status, $onTime === 0 ? 'accepted_late' : 'accepted_on_time', $comment);

        $actorName = $this->userDisplayName($user);
        $timeBadge = '';
        if ($onTime === 1) {
            $timeBadge = ' <span style="background:#dcfce7;color:#166534;padding:1px 6px;border-radius:3px;font-size:11px;">' . e(__('lightpm::messages.note_on_time')) . '</span>';
        } elseif ($onTime === 0) {
            $timeBadge = ' <span style="background:#fee2e2;color:#991b1b;padding:1px 6px;border-radius:3px;font-size:11px;">' . e(__('lightpm::messages.note_late')) . '</span>';
        }

        $this->postSystemNote(
            $conv,
            '<div data-lightpm-note="1" style="padding:8px 12px;background:#f0fdf4;border-left:4px solid #16a34a;border-radius:4px;">'
            . '🏁 <b>' . e(__('lightpm::messages.note_accepted')) . '</b> (' . e($actorName) . ')' . $timeBadge
            . ($comment !== '' ? '<br><div style="margin-top:4px;white-space:pre-line;">' . e($comment) . '</div>' : '')
            . '</div>',
            $uid
        );

        // Auto-complete parent checklist item if this is a promoted child sub-ticket
        $parentSubtasks = DB::table('lightpm_subtasks')
            ->where('linked_conversation_id', $conv->id)
            ->where('is_done', 0)
            ->get();
        foreach ($parentSubtasks as $ps) {
            DB::table('lightpm_subtasks')->where('id', $ps->id)->update([
                'is_done'         => 1,
                'done_at'         => $now,
                'done_by_user_id' => $uid,
                'report_text'     => $task->completion_report ?: ('#' . $conv->number),
            ]);
            $parentConv = Conversation::find((int)$ps->conversation_id);
            if ($parentConv) {
                $this->postSystemNote(
                    $parentConv,
                    '<div data-lightpm-note="1" style="padding:6px 10px;background:#f0fdf4;border-left:3px solid #16a34a;border-radius:4px;">'
                    . '✅ ' . e(__('lightpm::messages.note_subticket_done', ['num' => (int)$conv->number, 'title' => $ps->title]))
                    . '</div>',
                    $uid
                );
            }
        }

        return response()->json(['status' => 'success', 'message' => __('lightpm::messages.msg_accepted_ok')]);
    }

    // -----------------------------------------------------------------
    // Return Task for Rework (STRICT: Creator or Admin ONLY!)
    // -----------------------------------------------------------------
    public function reworkTask(Request $request, $id)
    {
        $conv = Conversation::find((int)$id);
        if (!$conv) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_not_found')], 404);
        }

        $user = auth()->user();
        $uid = (int)$user->id;
        $task = LightPMServiceProvider::ensureTaskRecord($conv, $uid);
        if (!$task) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_not_found')], 404);
        }

        if (!$this->isAdmin() && $uid !== (int)$task->creator_user_id) {
            return response()->json([
                'status'  => 'error',
                'message' => __('lightpm::messages.err_only_creator_rew'),
            ], 403);
        }

        $comment = trim((string)$request->input('comment', ''));
        if (mb_strlen($comment) < 5) {
            return response()->json([
                'status'  => 'error',
                'message' => __('lightpm::messages.err_rework_reason'),
            ], 422);
        }

        $now = date('Y-m-d H:i:s');
        DB::table('lightpm_tasks')->where('conversation_id', $conv->id)->update([
            'workflow_status' => 'rework',
            'updated_at'      => $now,
        ]);

        $this->setConversationStatus($conv, Conversation::STATUS_ACTIVE);
        $this->detachTag($conv->id, $this->tagSubmitted());
        $this->logEvent($conv->id, $uid, 'rework', $task->workflow_status, 'rework', $comment);

        $actorName = $this->userDisplayName($user);
        $this->postSystemNote(
            $conv,
            '<div data-lightpm-note="1" style="padding:8px 12px;background:#fef2f2;border-left:4px solid #dc2626;border-radius:4px;">'
            . '↩️ <b>' . e(__('lightpm::messages.note_rework')) . '</b> (' . e($actorName) . ')<br>'
            . '<div style="margin-top:4px;white-space:pre-line;">' . e($comment) . '</div>'
            . '</div>',
            $uid
        );

        return response()->json(['status' => 'success', 'message' => __('lightpm::messages.msg_rework_ok')]);
    }

    // -----------------------------------------------------------------
    // Group Subtasks / Checklist
    // -----------------------------------------------------------------
    public function addSubtask(Request $request, $id)
    {
        $conv = Conversation::find((int)$id);
        if (!$conv) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_not_found')], 404);
        }

        $title = trim((string)$request->input('title', ''));
        if (mb_strlen($title) < 3) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_subtask_title')], 422);
        }

        $uid = (int)auth()->id();
        LightPMServiceProvider::ensureTaskRecord($conv, $uid);

        $assigneeId = $request->filled('assignee_user_id') && ctype_digit((string)$request->input('assignee_user_id'))
            ? (int)$request->input('assignee_user_id')
            : null;
        $dueRaw = trim((string)$request->input('due_date', ''));
        $due = ($dueRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueRaw)) ? $dueRaw : null;

        $maxOrder = (int)DB::table('lightpm_subtasks')->where('conversation_id', $conv->id)->max('sort_order');
        DB::table('lightpm_subtasks')->insert([
            'conversation_id'  => $conv->id,
            'title'            => mb_substr($title, 0, 255),
            'assignee_user_id' => $assigneeId,
            'due_date'         => $due,
            'is_done'          => 0,
            'sort_order'       => $maxOrder + 1,
            'created_at'       => date('Y-m-d H:i:s'),
        ]);

        if ($assigneeId) {
            LightPMServiceProvider::grantInternalAccess($conv, [$assigneeId]);
        }

        $this->logEvent($conv->id, $uid, 'subtask_added', null, $title, null);
        return response()->json(['status' => 'success', 'message' => __('lightpm::messages.msg_subtask_added')]);
    }

    public function completeSubtask(Request $request, $subtaskId)
    {
        $sub = DB::table('lightpm_subtasks')->where('id', (int)$subtaskId)->first();
        if (!$sub) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_subtask_not_found')], 404);
        }

        $report = trim((string)$request->input('report_text', ''));
        if (mb_strlen($report) < 5) {
            return response()->json([
                'status'  => 'error',
                'message' => __('lightpm::messages.err_subtask_report'),
            ], 422);
        }

        $user = auth()->user();
        $uid = (int)$user->id;
        $now = date('Y-m-d H:i:s');

        DB::table('lightpm_subtasks')->where('id', $sub->id)->update([
            'is_done'         => 1,
            'done_at'         => $now,
            'done_by_user_id' => $uid,
            'report_text'     => $report,
        ]);

        $conv = Conversation::find((int)$sub->conversation_id);
        if ($conv) {
            $actorName = $this->userDisplayName($user);
            $this->postSystemNote(
                $conv,
                '<div data-lightpm-note="1" style="padding:6px 10px;background:#f0fdf4;border-left:3px solid #16a34a;border-radius:4px;">'
                . '✅ <b>' . e(__('lightpm::messages.note_subtask_done')) . '</b> «' . e($sub->title) . '» (' . e($actorName) . ')<br>'
                . '<div style="margin-top:3px;white-space:pre-line;">' . e($report) . '</div>'
                . '</div>',
                $uid
            );
            $this->logEvent($conv->id, $uid, 'subtask_done', null, $sub->title, $report);
        }

        return response()->json(['status' => 'success', 'message' => __('lightpm::messages.msg_subtask_done')]);
    }

    public function reopenSubtask(Request $request, $subtaskId)
    {
        $sub = DB::table('lightpm_subtasks')->where('id', (int)$subtaskId)->first();
        if (!$sub) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_subtask_not_found')], 404);
        }
        $uid = (int)auth()->id();
        DB::table('lightpm_subtasks')->where('id', $sub->id)->update([
            'is_done'         => 0,
            'done_at'         => null,
            'done_by_user_id' => null,
        ]);
        $this->logEvent((int)$sub->conversation_id, $uid, 'subtask_reopened', 'done', 'open', $sub->title);
        return response()->json(['status' => 'success']);
    }

    public function deleteSubtask(Request $request, $subtaskId)
    {
        $sub = DB::table('lightpm_subtasks')->where('id', (int)$subtaskId)->first();
        if (!$sub) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_subtask_not_found')], 404);
        }
        $task = DB::table('lightpm_tasks')->where('conversation_id', (int)$sub->conversation_id)->first();
        $uid = (int)auth()->id();
        if (!$this->isAdmin() && (!$task || $uid !== (int)$task->creator_user_id)) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_subtask_del_perm')], 403);
        }
        DB::table('lightpm_subtasks')->where('id', $sub->id)->delete();
        return response()->json(['status' => 'success']);
    }

    // -----------------------------------------------------------------
    // 1-Click Promote Subtask -> Linked Internal Sub-Ticket
    // -----------------------------------------------------------------
    public function promoteSubtask(Request $request, $subtaskId)
    {
        $sub = DB::table('lightpm_subtasks')->where('id', (int)$subtaskId)->first();
        if (!$sub) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_subtask_not_found')], 404);
        }
        if (!empty($sub->linked_conversation_id)) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_subtask_promoted')], 422);
        }

        $parent = Conversation::find((int)$sub->conversation_id);
        if (!$parent) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_not_found')], 404);
        }

        $parentTask = LightPMServiceProvider::ensureTaskRecord($parent, (int)auth()->id());
        $user = auth()->user();
        $uid = (int)$user->id;
        $now = date('Y-m-d H:i:s');

        $child = new Conversation();
        $child->type               = $parent->type;
        $child->mailbox_id         = $parent->mailbox_id;
        $child->folder_id          = $parent->folder_id;
        $child->status             = Conversation::STATUS_ACTIVE;
        $child->state              = Conversation::STATE_PUBLISHED;
        $child->subject            = mb_substr(__('lightpm::messages.subticket_prefix', ['num' => $parent->number]) . ' ' . $sub->title, 0, 250);
        $child->preview            = mb_substr(__('lightpm::messages.subticket_preview', ['num' => $parent->number, 'subject' => $parent->subject]), 0, 250);
        $child->user_id            = $sub->assignee_user_id ?: $parent->user_id;
        $child->created_by_user_id = $uid;
        $child->customer_id        = $parent->customer_id;
        $child->customer_email     = $parent->customer_email;
        $child->source_via         = Conversation::PERSON_USER;
        $child->source_type        = Conversation::SOURCE_TYPE_WEB;
        $child->last_reply_at      = $now;
        $child->last_reply_from    = Conversation::PERSON_USER;
        $child->threads_count      = 1;
        $child->number             = (int)DB::table('conversations')->max('number') + 1;
        $child->save();

        try {
            if ($parent->type == Conversation::TYPE_CUSTOM) {
                $child->setMeta('internal_conversations.is_public', (bool)$parent->getMeta('internal_conversations.is_public', false));
                $child->save();
                LightPMServiceProvider::grantInternalAccess($child, [
                    $uid,
                    (int)($parentTask->creator_user_id ?? 0),
                    (int)($sub->assignee_user_id ?? 0),
                    (int)$child->user_id,
                ]);
            }
        } catch (\Throwable $e) {
            // Optional InternalConversations metadata
        }

        $this->postSystemNote(
            $child,
            '<div data-lightpm-note="1" style="padding:8px 12px;background:#eff6ff;border-left:4px solid #2563eb;border-radius:4px;">'
            . '📌 <b>' . e(__('lightpm::messages.note_subticket_head', ['num' => (int)$parent->number])) . '</b><br>'
            . '<b>' . e(__('lightpm::messages.note_master_task')) . '</b> ' . e($parent->subject) . '<br>'
            . '<b>' . e(__('lightpm::messages.note_subtask_item')) . '</b> ' . e($sub->title)
            . ($sub->due_date ? '<br><b>' . e(__('lightpm::messages.col_due_date')) . ':</b> ' . e(date('d.m.Y', strtotime($sub->due_date))) : '')
            . '</div>',
            $uid
        );

        $childDue = $sub->due_date ?: ($parentTask ? $parentTask->due_date : null);
        DB::table('lightpm_tasks')->insert([
            'conversation_id'   => $child->id,
            'project_id'        => $parentTask ? $parentTask->project_id : null,
            'creator_user_id'   => $parentTask ? (int)$parentTask->creator_user_id : $uid,
            'due_date'          => $childDue,
            'original_due_date' => $childDue,
            'workflow_status'   => 'in_progress',
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);

        try {
            if (Schema::hasTable('linked_conversations')) {
                DB::table('linked_conversations')->insert([
                    'conversation_id'        => $parent->id,
                    'linked_conversation_id' => $child->id,
                    'created_at'             => $now,
                    'updated_at'             => $now,
                ]);
            }
        } catch (\Throwable $e) {
            // Ignore if table schema differs
        }

        DB::table('lightpm_subtasks')->where('id', $sub->id)->update([
            'linked_conversation_id' => $child->id,
        ]);

        $this->postSystemNote(
            $parent,
            '<div data-lightpm-note="1" style="padding:6px 10px;background:#eff6ff;border-left:3px solid #2563eb;border-radius:4px;">'
            . '↗️ ' . e(__('lightpm::messages.note_promoted', ['title' => $sub->title, 'num' => (int)$child->number]))
            . '</div>',
            $uid
        );

        $this->logEvent($parent->id, $uid, 'subtask_promoted', $sub->title, '#' . $child->number, null);

        return response()->json([
            'status'       => 'success',
            'child_id'     => $child->id,
            'child_number' => $child->number,
            'child_url'    => route('conversations.view', ['id' => $child->id]),
        ]);
    }

    // -----------------------------------------------------------------
    // Projects (Lightweight Portfolios)
    // -----------------------------------------------------------------
    public function createProject(Request $request)
    {
        $name = trim((string)$request->input('name', ''));
        if (mb_strlen($name) < 2) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_project_name')], 422);
        }

        $code = strtoupper(trim((string)$request->input('code', '')));
        $color = trim((string)$request->input('color', '#2563eb'));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = '#2563eb';
        }
        $targetRaw = trim((string)$request->input('target_date', ''));
        $targetDate = ($targetRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetRaw)) ? $targetRaw : null;
        $ownerId = $request->filled('owner_user_id') && ctype_digit((string)$request->input('owner_user_id'))
            ? (int)$request->input('owner_user_id')
            : (int)auth()->id();

        $now = date('Y-m-d H:i:s');
        $id = DB::table('lightpm_projects')->insertGetId([
            'code'          => $code !== '' ? mb_substr($code, 0, 32) : null,
            'name'          => mb_substr($name, 0, 160),
            'description'   => trim((string)$request->input('description', '')) ?: null,
            'color'         => $color,
            'owner_user_id' => $ownerId,
            'target_date'   => $targetDate,
            'status'        => 'active',
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        return response()->json(['status' => 'success', 'id' => $id, 'name' => $name]);
    }

    public function updateProject(Request $request, $id)
    {
        $proj = DB::table('lightpm_projects')->where('id', (int)$id)->first();
        if (!$proj) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_project_not_found')], 404);
        }

        $status = (string)$request->input('status', $proj->status);
        if (!in_array($status, ['active', 'on_hold', 'completed', 'archived'], true)) {
            $status = $proj->status;
        }
        $name = trim((string)$request->input('name', $proj->name)) ?: $proj->name;
        $codeRaw = trim((string)$request->input('code', (string)($proj->code ?? '')));
        $code = $codeRaw !== '' ? mb_substr(strtoupper($codeRaw), 0, 32) : null;
        $color = trim((string)$request->input('color', (string)($proj->color ?? '#2563eb')));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            $color = $proj->color ?: '#2563eb';
        }
        $targetRaw = trim((string)$request->input('target_date', (string)($proj->target_date ?? '')));
        $targetDate = ($targetRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetRaw)) ? $targetRaw : null;

        DB::table('lightpm_projects')->where('id', (int)$id)->update([
            'name'        => mb_substr($name, 0, 160),
            'code'        => $code,
            'color'       => $color,
            'status'      => $status,
            'target_date' => $targetDate,
            'updated_at'  => date('Y-m-d H:i:s'),
        ]);

        return response()->json(['status' => 'success']);
    }

    // -----------------------------------------------------------------
    // Admin Settings (Enabled Mailboxes & Virtual no-IMAP Mailboxes)
    // -----------------------------------------------------------------
    public function saveSettings(Request $request)
    {
        if (!$this->isAdmin()) {
            return response()->json(['status' => 'error', 'message' => __('lightpm::messages.err_admin_only')], 403);
        }

        $enabled = array_values(array_unique(array_map('intval', (array)$request->input('mailbox_ids', []))));
        $virtual = array_values(array_unique(array_map('intval', (array)$request->input('virtual_mailbox_ids', []))));
        $requireDue = $request->input('require_due_date') ? '1' : '0';

        DB::table('options')->updateOrInsert(
            ['name' => 'lightpm.mailbox_ids'],
            ['value' => json_encode($enabled)]
        );
        DB::table('options')->updateOrInsert(
            ['name' => 'lightpm.virtual_mailbox_ids'],
            ['value' => json_encode($virtual)]
        );
        DB::table('options')->updateOrInsert(
            ['name' => 'lightpm.require_due_date'],
            ['value' => $requireDue]
        );
        LightPMServiceProvider::clearStaticCache();

        return response()->json(['status' => 'success', 'message' => __('lightpm::messages.msg_settings_saved')]);
    }
}
}
