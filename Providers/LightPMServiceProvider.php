<?php

namespace Modules\LightPM\Providers;

use App\Conversation;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

if (!class_exists(\Modules\LightPM\Providers\LightPMServiceProvider::class)) {
class LightPMServiceProvider extends ServiceProvider
{
    private static $cachedMailboxIds = null;
    private static $cachedVirtualIds = null;
    private static $cachedRequireDue = null;
    private static $hasMultiAssign = null;
    private static $renderedSidebarFor = [];

    public static function hasMultiAssignTable(): bool
    {
        if (self::$hasMultiAssign !== null) {
            return self::$hasMultiAssign;
        }
        try {
            self::$hasMultiAssign = Schema::hasTable('multi_assign_conversation_user');
        } catch (\Throwable $e) {
            self::$hasMultiAssign = false;
        }
        return self::$hasMultiAssign;
    }

    /**
     * Ensure involved staff (creator, primary assignee, co-assignees, subtask owners)
     * automatically have visibility access in InternalConversations metadata.
     */
    public static function grantInternalAccess($conversation, array $extraUserIds = []): void
    {
        try {
            if (is_numeric($conversation)) {
                $conversation = Conversation::find((int)$conversation);
            }
            if (!$conversation || !self::isInternalType($conversation)) {
                return;
            }
            $candidates = [];
            foreach (array_merge($extraUserIds, [(int)$conversation->user_id, (int)$conversation->created_by_user_id]) as $uid) {
                $uid = (int)$uid;
                if ($uid > 0 && !in_array($uid, $candidates, true)) {
                    $candidates[] = $uid;
                }
            }
            if (empty($candidates)) {
                return;
            }
            $mailbox = $conversation->mailbox;
            $rawConnected = $conversation->getMeta('internal_conversations.users', []);
            if (!is_array($rawConnected)) {
                $rawConnected = [];
            }
            $connected = array_values(array_unique(array_map('strval', $rawConnected)));
            $changed = false;
            foreach ($candidates as $uid) {
                if (in_array((string)$uid, $connected, true)) {
                    continue;
                }
                if ($mailbox && method_exists($mailbox, 'userHasAccess') && !$mailbox->userHasAccess($uid)) {
                    continue;
                }
                $connected[] = (string)$uid;
                $changed = true;
            }
            if ($changed) {
                $conversation->setMeta('internal_conversations.users', $connected);
                $conversation->save();
            }
        } catch (\Throwable $e) {
            // Optional InternalConversations integration — never break ticket operations
        }
    }

    public static function isDueDateRequired(): bool
    {
        if (self::$cachedRequireDue !== null) {
            return self::$cachedRequireDue;
        }
        try {
            $row = DB::table('options')->where('name', 'lightpm.require_due_date')->first();
            self::$cachedRequireDue = ($row && in_array(strtolower((string)$row->value), ['1', 'true', 'yes'], true));
        } catch (\Throwable $e) {
            self::$cachedRequireDue = false;
        }
        return self::$cachedRequireDue;
    }

    public static function getEnabledMailboxIds(): array
    {
        if (self::$cachedMailboxIds !== null) {
            return self::$cachedMailboxIds;
        }
        try {
            $row = DB::table('options')->where('name', 'lightpm.mailbox_ids')->first();
            $raw = $row ? $row->value : '[]';
            $arr = json_decode((string)$raw, true);
            self::$cachedMailboxIds = is_array($arr) ? array_values(array_unique(array_map('intval', $arr))) : [];
        } catch (\Throwable $e) {
            self::$cachedMailboxIds = [];
        }
        return self::$cachedMailboxIds;
    }

    public static function getVirtualMailboxIds(): array
    {
        if (self::$cachedVirtualIds !== null) {
            return self::$cachedVirtualIds;
        }
        try {
            $row = DB::table('options')->where('name', 'lightpm.virtual_mailbox_ids')->first();
            $raw = $row ? $row->value : '[]';
            $arr = json_decode((string)$raw, true);
            self::$cachedVirtualIds = is_array($arr) ? array_values(array_unique(array_map('intval', $arr))) : [];
        } catch (\Throwable $e) {
            self::$cachedVirtualIds = [];
        }
        return self::$cachedVirtualIds;
    }

    public static function clearStaticCache(): void
    {
        self::$cachedMailboxIds = null;
        self::$cachedVirtualIds = null;
        self::$cachedRequireDue = null;
    }

    public static function isInternalType($conversation): bool
    {
        if (!$conversation) {
            return false;
        }
        $type = (int)$conversation->type;
        return $type > 0 && !in_array($type, [1, 2, 3], true);
    }

    public static function shouldRenderForConversation($conversation, $mailbox = null): bool
    {
        if (!$conversation || empty($conversation->id)) {
            return false;
        }
        $mbId = $mailbox ? (int)$mailbox->id : (int)$conversation->mailbox_id;
        if (in_array($mbId, self::getEnabledMailboxIds(), true)) {
            return true;
        }
        if (self::isInternalType($conversation)) {
            return true;
        }
        try {
            $exists = DB::table('lightpm_tasks')->where('conversation_id', (int)$conversation->id)->exists();
            return (bool)$exists;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function applyCreateFormFields($conversation, $request, int $actorId = 0): void
    {
        if (!$conversation || empty($conversation->id) || !self::shouldRenderForConversation($conversation)) {
            return;
        }
        $hasProj = $request && $request->has('lightpm_project_id');
        $hasDue  = $request && $request->has('lightpm_due_date');
        $rawProj = $hasProj ? trim((string)$request->input('lightpm_project_id', '')) : null;
        $rawDue  = $hasDue  ? trim((string)$request->input('lightpm_due_date', '')) : null;
        $cleanProj = ($rawProj !== null && $rawProj !== '' && ctype_digit($rawProj)) ? (int)$rawProj : null;
        $cleanDue  = ($rawDue !== null && $rawDue !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDue)) ? $rawDue : null;

        $task = self::ensureTaskRecord($conversation, $actorId, $cleanProj, $cleanDue);
        if (!$task || (!$hasProj && !$hasDue)) {
            return;
        }

        // Update draft/newly created task row if project or due date was chosen after draft autosave
        $isCreateReq = !empty($request->input('is_create'))
            || ((int)$conversation->state === Conversation::STATE_DRAFT)
            || ((int)$conversation->threads_count <= 1);
        if (!$isCreateReq) {
            return;
        }

        $upd = [];
        if ($hasProj && $cleanProj !== null && (int)$task->project_id !== $cleanProj) {
            $upd['project_id'] = $cleanProj;
        }
        if ($hasDue && $cleanDue !== null && (string)$task->due_date !== $cleanDue) {
            $upd['due_date'] = $cleanDue;
            if (empty($task->original_due_date)) {
                $upd['original_due_date'] = $cleanDue;
            }
        }
        if (!empty($upd)) {
            $upd['updated_at'] = date('Y-m-d H:i:s');
            try {
                DB::table('lightpm_tasks')->where('conversation_id', (int)$conversation->id)->update($upd);
            } catch (\Throwable $e) {
                // Ignore
            }
        }
    }

    public static function ensureTaskRecord($conversation, int $actorId = 0, $projectId = null, $dueDate = null)
    {
        if (!$conversation || empty($conversation->id)) {
            return null;
        }
        $convId = (int)$conversation->id;
        try {
            $task = DB::table('lightpm_tasks')->where('conversation_id', $convId)->first();
            if ($task) {
                return $task;
            }
            $creatorId = (int)($conversation->created_by_user_id ?: ($actorId ?: (auth()->id() ?: 1)));
            $status = ((int)$conversation->status === Conversation::STATUS_CLOSED) ? 'accepted' : 'in_progress';
            $now = date('Y-m-d H:i:s');
            $cleanProj = ($projectId && ctype_digit((string)$projectId)) ? (int)$projectId : null;
            $cleanDue  = ($dueDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$dueDate)) ? (string)$dueDate : null;

            DB::table('lightpm_tasks')->insert([
                'conversation_id'   => $convId,
                'project_id'        => $cleanProj,
                'creator_user_id'   => $creatorId,
                'due_date'          => $cleanDue,
                'original_due_date' => $cleanDue,
                'workflow_status'   => $status,
                'created_at'        => $now,
                'updated_at'        => $now,
            ]);
            DB::table('lightpm_events')->insert([
                'conversation_id' => $convId,
                'actor_user_id'   => $actorId ?: $creatorId,
                'event_type'      => 'created',
                'new_value'       => $cleanDue ? ($status . ' (due ' . $cleanDue . ')') : $status,
                'created_at'      => $now,
            ]);
            return DB::table('lightpm_tasks')->where('conversation_id', $convId)->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function boot()
    {
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'lightpm');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'lightpm');

        if (!$this->app->routesAreCached()) {
            require __DIR__ . '/../Http/routes.php';
        }

        // 1. Virtual no-IMAP task mailboxes: active for UI & Workflows, safely skipped by FetchEmails
        \Eventy::addFilter('mailbox.in_active', function ($in_active, $mailbox) {
            if (!$mailbox || !empty($mailbox->in_server)) {
                return $in_active;
            }
            $virtualIds = self::getVirtualMailboxIds();
            if (in_array((int)$mailbox->id, $virtualIds, true)) {
                if (in_array('freescout:fetch-emails', $_SERVER['argv'] ?? [], true)) {
                    return false;
                }
                foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 20) as $frame) {
                    if (isset($frame['class']) && strpos($frame['class'], 'FetchEmails') !== false) {
                        return false;
                    }
                }
                return true;
            }
            return $in_active;
        }, 20, 2);

        // 2. Top navbar entry "LightPM" with live counter of attention-needed tasks
        \Eventy::addAction('menu.append', function () {
            $user = auth()->user();
            if (!$user) {
                return;
            }
            $badgeCount = 0;
            try {
                $uid = (int)$user->id;
                $isAdmin = ($user->role == User::ROLE_ADMIN);
                $q = DB::table('lightpm_tasks as t')
                    ->join('conversations as c', 'c.id', '=', 't.conversation_id')
                    ->where('c.state', Conversation::STATE_PUBLISHED)
                    ->where('t.workflow_status', '!=', 'accepted')
                    ->where(function ($w) use ($uid, $isAdmin) {
                        $w->where(function ($w1) use ($uid, $isAdmin) {
                            $w1->where('t.workflow_status', 'submitted');
                            if (!$isAdmin) {
                                $w1->where('t.creator_user_id', $uid);
                            }
                        })
                        ->orWhere(function ($w2) use ($uid, $isAdmin) {
                            $w2->whereNotNull('t.due_date')
                               ->whereRaw('t.due_date < CURDATE()');
                            if (!$isAdmin) {
                                $hasMa = self::hasMultiAssignTable();
                                $w2->where(function ($w3) use ($uid, $hasMa) {
                                    $w3->where('c.user_id', $uid)
                                       ->orWhere('t.creator_user_id', $uid);
                                    if ($hasMa) {
                                        $w3->orWhereExists(function ($sub) use ($uid) {
                                            $sub->select(DB::raw(1))
                                                ->from('multi_assign_conversation_user as ma')
                                                ->whereRaw('ma.conversation_id = c.id')
                                                ->where('ma.user_id', $uid);
                                        });
                                    }
                                });
                            }
                        });
                    });
                $badgeCount = (int)$q->count();
            } catch (\Throwable $e) {
                $badgeCount = 0;
            }

            $activeClass = \Route::is('lightpm.*') ? ' active' : '';
            $url = route('lightpm.dashboard');
            $badgeHtml = $badgeCount > 0
                ? ' <span class="badge" style="background:#ef4444;color:#fff;font-size:10px;padding:2px 5px;margin-left:3px;border-radius:10px;">' . $badgeCount . '</span>'
                : '';
            echo '<li class="lightpm-nav-item' . $activeClass . '"><a href="' . e($url) . '"><i class="glyphicon glyphicon-tasks" style="margin-right:4px;"></i>' . e(__('lightpm::messages.nav_label')) . $badgeHtml . '</a></li>';
        }, 20);

        // 3. Create-ticket form in LightPM mailboxes: add Project & Due Date + auto-switch to Internal Conversation
        \Eventy::addAction('conversation.create_form.before_subject', function ($conversation, $mailbox, $thread) {
            if (!$mailbox || !in_array((int)$mailbox->id, self::getEnabledMailboxIds(), true)) {
                return;
            }
            try {
                $projects = DB::table('lightpm_projects')
                    ->whereIn('status', ['active', 'on_hold'])
                    ->orderBy('name')
                    ->get();
                $reqProj = request() ? (string)request()->input('project_id', '') : '';
                $selectedProjectId = ctype_digit($reqProj) ? (int)$reqProj : 0;
                echo view('lightpm::create-fields', [
                    'mailbox'           => $mailbox,
                    'projects'          => $projects,
                    'selectedProjectId' => $selectedProjectId,
                    'requireDueDate'    => self::isDueDateRequired(),
                ])->render();
            } catch (\Throwable $e) {
                // Ignore if table missing
            }
        }, 25, 3);

        // 4. Auto-initialize lightpm_tasks & capture Project / Due Date on BOTH send_reply_save (handles draft autosave + InternalConversations) and created_by_user
        \Eventy::addAction('conversation.send_reply_save', function ($conversation, $request) {
            if ($conversation && self::shouldRenderForConversation($conversation)) {
                $actorId = auth()->id() ? (int)auth()->id() : (int)$conversation->created_by_user_id;
                self::applyCreateFormFields($conversation, $request, $actorId);
                self::grantInternalAccess($conversation, [$actorId, (int)$conversation->user_id]);
            }
        }, 25, 2);

        \Eventy::addAction('conversation.created_by_user', function ($conversation, $thread, $user) {
            if (self::shouldRenderForConversation($conversation)) {
                $actorId = $user ? (int)$user->id : 0;
                self::applyCreateFormFields($conversation, request(), $actorId);
                self::grantInternalAccess($conversation, [$actorId, (int)$conversation->user_id]);
            }
        }, 20, 3);

        // 4b. Auto-grant InternalConversations access when main assignee changes or MultiAssign adds a co-assignee
        \Eventy::addAction('conversation.user_changed', function ($conversation, $user) {
            if ($conversation && !empty($conversation->user_id)) {
                self::grantInternalAccess($conversation, [(int)$conversation->user_id]);
            }
        }, 20, 2);

        if (class_exists(\Modules\MultiAssign\Entities\ConversationAssignee::class)) {
            \Modules\MultiAssign\Entities\ConversationAssignee::created(function ($assignee) {
                if (!empty($assignee->conversation_id) && !empty($assignee->user_id)) {
                    self::grantInternalAccess((int)$assignee->conversation_id, [(int)$assignee->user_id]);
                }
            });
        }

        // 4c. Let MultiAssign co-assignees & LightPM subtask assignees pass Conversation::isAssignedToUser()
        // Fixes 403 Forbidden when users with PERM_VIEW_ONLY_ASSIGNED open or reply to co-assigned tasks.
        \Eventy::addFilter('conversation.is_user_assignee', function ($isAssignee, $conversation, $userId) {
            if ($isAssignee || !$conversation || empty($conversation->id) || !$userId) {
                return $isAssignee;
            }
            $cid = (int)$conversation->id;
            $uid = (int)$userId;
            try {
                if (self::hasMultiAssignTable()) {
                    $inMa = DB::table('multi_assign_conversation_user')
                        ->where('conversation_id', $cid)
                        ->where('user_id', $uid)
                        ->exists();
                    if ($inMa) {
                        return true;
                    }
                }
                $inSub = DB::table('lightpm_subtasks')
                    ->where('conversation_id', $cid)
                    ->where('assignee_user_id', $uid)
                    ->exists();
                if ($inSub) {
                    return true;
                }
            } catch (\Throwable $e) {
                // Ignore
            }
            return $isAssignee;
        }, 20, 3);

        // 5. Right sidebar widget on task / internal conversations
        // Note: FreeScout skips `conversation.after_prev_convs` for InternalConversations (no customer block),
        // so we attach to BOTH `conversation.after_customer_sidebar` (priority 25, right under Users & Teams)
        // and `conversation.after_prev_convs`, guarded by $renderedSidebarFor to render strictly once.
        $renderSidebar = function ($conversation, $mailbox = null) {
            if (!$conversation || empty($conversation->id)) {
                return;
            }
            $cid = (int)$conversation->id;
            if (!empty(self::$renderedSidebarFor[$cid])) {
                return;
            }
            if (!$mailbox && !empty($conversation->mailbox_id)) {
                $mailbox = $conversation->mailbox;
            }
            if (!self::shouldRenderForConversation($conversation, $mailbox)) {
                return;
            }
            $user = auth()->user();
            if (!$user) {
                return;
            }

            $task = self::ensureTaskRecord($conversation, (int)$user->id);
            if (!$task) {
                return;
            }
            self::$renderedSidebarFor[$cid] = true;

            try {
                $projects = DB::table('lightpm_projects')
                    ->whereIn('status', ['active', 'on_hold'])
                    ->orderBy('name')
                    ->get();

                $subtasks = DB::table('lightpm_subtasks as s')
                    ->leftJoin('users as ua', 'ua.id', '=', 's.assignee_user_id')
                    ->leftJoin('users as ud', 'ud.id', '=', 's.done_by_user_id')
                    ->leftJoin('conversations as lc', 'lc.id', '=', 's.linked_conversation_id')
                    ->select(
                        's.*',
                        DB::raw("TRIM(CONCAT_WS(' ', ua.first_name, ua.last_name)) as assignee_name"),
                        DB::raw("TRIM(CONCAT_WS(' ', ud.first_name, ud.last_name)) as done_by_name"),
                        'lc.number as linked_ticket_number',
                        'lc.status as linked_ticket_status'
                    )
                    ->where('s.conversation_id', $cid)
                    ->orderBy('s.sort_order')
                    ->orderBy('s.id')
                    ->get();

                $allUsers = DB::table('users')
                    ->where('status', User::STATUS_ACTIVE)
                    ->orderBy('first_name')
                    ->orderBy('last_name')
                    ->get();

                $creator = null;
                $assignee = null;
                foreach ($allUsers as $u) {
                    if ((int)$u->id === (int)$task->creator_user_id) {
                        $creator = $u;
                    }
                    if ((int)$u->id === (int)$conversation->user_id) {
                        $assignee = $u;
                    }
                }

                // Respect FreeScout's native per-mailbox access & hidden-admin flags (mailbox_user.hide = 1)
                $users = ($mailbox && method_exists($mailbox, 'usersAssignable'))
                    ? $mailbox->usersAssignable(true)
                    : $allUsers;

                $isAdmin = ($user->role == User::ROLE_ADMIN);
                $isCreator = ((int)$user->id === (int)$task->creator_user_id);
                $canAccept = ($isAdmin || $isCreator);
                $canEditMeta = ($isAdmin || $isCreator);

                $overdueDays = 0;
                $daysLeft = null;
                if (!empty($task->due_date) && $task->workflow_status !== 'accepted') {
                    $dueTs = strtotime($task->due_date . ' 00:00:00');
                    $todayTs = strtotime(date('Y-m-d') . ' 00:00:00');
                    $diff = (int)round(($dueTs - $todayTs) / 86400);
                    if ($diff < 0) {
                        $overdueDays = abs($diff);
                    } else {
                        $daysLeft = $diff;
                    }
                }

                echo view('lightpm::sidebar', [
                    'conversation' => $conversation,
                    'mailbox'      => $mailbox,
                    'task'         => $task,
                    'projects'     => $projects,
                    'subtasks'     => $subtasks,
                    'users'        => $users,
                    'creator'      => $creator,
                    'assignee'     => $assignee,
                    'currentUser'  => $user,
                    'isAdmin'      => $isAdmin,
                    'isCreator'    => $isCreator,
                    'canAccept'    => $canAccept,
                    'canEditMeta'  => $canEditMeta,
                    'overdueDays'  => $overdueDays,
                    'daysLeft'     => $daysLeft,
                ])->render();
            } catch (\Throwable $e) {
                // Fail silently if schema is not migrated yet
            }
        };

        \Eventy::addAction('conversation.after_customer_sidebar', function ($conversation) use ($renderSidebar) {
            $renderSidebar($conversation, null);
        }, 25, 1);

        \Eventy::addAction('conversation.after_prev_convs', function ($conversation, $mailbox) use ($renderSidebar) {
            $renderSidebar($conversation, $mailbox);
        }, 15, 2);
    }

    public function register()
    {
        //
    }
}
}
