{{-- LightPM Right Sidebar Panel (i18n EN/RU/UK + CSP Nonce + Light & Dark Mode html.dm) --}}
@php
    $subTotal = count($subtasks);
    $subDone  = 0;
    foreach ($subtasks as $st) {
        if (!empty($st->is_done)) $subDone++;
    }
    $subPct = $subTotal > 0 ? (int)round($subDone * 100 / $subTotal) : 0;

    $statusMeta = [
        'in_progress' => ['label' => '⏳ ' . __('lightpm::messages.st_in_progress'), 'cls' => 'lpm-st-progress'],
        'rework'      => ['label' => '↩️ ' . __('lightpm::messages.st_rework'),      'cls' => 'lpm-st-rework'],
        'submitted'   => ['label' => '🟡 ' . __('lightpm::messages.st_submitted'),   'cls' => 'lpm-st-submitted'],
        'accepted'    => ['label' => '✅ ' . __('lightpm::messages.st_accepted'),    'cls' => 'lpm-st-accepted'],
    ];
    $curMeta = $statusMeta[$task->workflow_status] ?? $statusMeta['in_progress'];
    $creatorName = $creator ? trim(($creator->first_name ?? '') . ' ' . ($creator->last_name ?? '')) : ('#' . $task->creator_user_id);
    $assigneeName = $assignee ? trim(($assignee->first_name ?? '') . ' ' . ($assignee->last_name ?? '')) : __('lightpm::messages.unassigned');

    $jsI18n = [
        'saving'          => __('lightpm::messages.msg_saving'),
        'net_error'       => __('lightpm::messages.msg_net_error'),
        'req_error'       => __('lightpm::messages.msg_req_error'),
        'proj_created'    => __('lightpm::messages.msg_proj_created_hint'),
        'confirm_del_sub' => __('lightpm::messages.confirm_delete_sub'),
        'confirm_promote' => __('lightpm::messages.confirm_promote_sub'),
        'confirm_accept'  => __('lightpm::messages.confirm_accept'),
    ];
@endphp

<style nonce="{{ \Helper::cspNonce() }}">
    .lpm-panel {
        margin: 12px 0;
        border: 1px solid #dbe2ea;
        border-radius: 6px;
        background: #ffffff;
        font-size: 12px;
        color: #1e293b;
        overflow: hidden;
    }
    .lpm-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 8px 10px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        font-weight: 700;
        font-size: 12.5px;
    }
    .lpm-body { padding: 9px 10px; }
    .lpm-badge {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 10px;
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }
    .lpm-st-progress  { background: #dbeafe; color: #1e40af; }
    .lpm-st-rework    { background: #fee2e2; color: #991b1b; }
    .lpm-st-submitted { background: #fef3c7; color: #92400e; }
    .lpm-st-accepted  { background: #dcfce7; color: #166534; }
    .lpm-overdue-pill { background: #fee2e2; color: #b91c1c; padding: 2px 6px; border-radius: 4px; font-weight: 700; font-size: 11px; }
    .lpm-due-soon     { background: #fef3c7; color: #92400e; padding: 2px 6px; border-radius: 4px; font-weight: 700; font-size: 11px; }
    .lpm-due-ok       { background: #e0f2fe; color: #075985; padding: 2px 6px; border-radius: 4px; font-weight: 600; font-size: 11px; }

    .lpm-row { margin-bottom: 7px; }
    .lpm-label { display: block; font-size: 11px; font-weight: 600; color: #64748b; margin-bottom: 2px; }
    .lpm-input, .lpm-select, .lpm-textarea {
        width: 100%;
        padding: 4px 7px;
        border: 1px solid #cbd5e1;
        border-radius: 4px;
        font-size: 12px;
        background: #fff;
        color: #0f172a;
        box-sizing: border-box;
    }
    .lpm-textarea { min-height: 58px; resize: vertical; }
    .lpm-btn {
        display: inline-block;
        padding: 4px 9px;
        border-radius: 4px;
        border: 1px solid transparent;
        font-size: 11.5px;
        font-weight: 600;
        cursor: pointer;
        line-height: 1.3;
    }
    .lpm-btn-primary { background: #2563eb; color: #fff; }
    .lpm-btn-primary:hover { background: #1d4ed8; }
    .lpm-btn-warn    { background: #f59e0b; color: #fff; }
    .lpm-btn-warn:hover { background: #d97706; }
    .lpm-btn-success { background: #16a34a; color: #fff; }
    .lpm-btn-success:hover { background: #15803d; }
    .lpm-btn-danger  { background: #dc2626; color: #fff; }
    .lpm-btn-danger:hover { background: #b91c1c; }
    .lpm-btn-ghost   { background: #f1f5f9; color: #334155; border-color: #cbd5e1; }
    .lpm-btn-ghost:hover { background: #e2e8f0; }
    .lpm-btn-xs { padding: 2px 6px; font-size: 10.5px; }
    .lpm-btn-block { width: 100%; text-align: center; padding: 6px 10px; }

    .lpm-divider { border-top: 1px dashed #e2e8f0; margin: 9px 0; }
    .lpm-progress-bar { height: 6px; background: #e2e8f0; border-radius: 4px; overflow: hidden; margin: 4px 0 7px; }
    .lpm-progress-fill { height: 100%; background: #16a34a; transition: width 0.2s; }

    .lpm-sub-item {
        padding: 5px 6px;
        margin-bottom: 5px;
        border: 1px solid #e2e8f0;
        border-radius: 4px;
        background: #f8fafc;
    }
    .lpm-sub-item.is-done { background: #f0fdf4; border-color: #bbf7d0; }
    .lpm-sub-title { font-weight: 600; color: #0f172a; line-height: 1.3; }
    .lpm-sub-item.is-done .lpm-sub-title { text-decoration: line-through; color: #166534; }
    .lpm-sub-meta { font-size: 10.5px; color: #64748b; margin-top: 2px; }
    .lpm-sub-actions { margin-top: 4px; display: flex; flex-wrap: wrap; gap: 4px; }
    .lpm-inline-box {
        margin-top: 6px;
        padding: 7px;
        border: 1px solid #cbd5e1;
        border-radius: 4px;
        background: #f8fafc;
    }
    .lpm-msg { margin-top: 6px; font-size: 11px; font-weight: 600; }
    .lpm-msg-err { color: #dc2626; }
    .lpm-msg-ok  { color: #16a34a; }
    .lpm-review-banner {
        margin-bottom: 9px;
        padding: 8px;
        border: 1px solid #f59e0b;
        border-left: 4px solid #f59e0b;
        border-radius: 5px;
        background: #fffbeb;
    }
    .lpm-review-banner-title {
        font-weight: 700;
        font-size: 12px;
        color: #92400e;
        margin-bottom: 6px;
    }
    /* Keep InternalConversations access list compact so LightPM panel fits on screen without scrolling */
    .conv-sidebar-block.users-block ul {
        max-height: 135px !important;
        overflow-y: auto !important;
        padding-right: 4px;
    }

    /* FreeScout 1.8.255 Dark Mode (html.dm) */
    html.dm .lpm-panel { background: #1e293b; border-color: #334155; color: #e2e8f0; }
    html.dm .lpm-head  { background: #0f172a; border-bottom-color: #334155; color: #f1f5f9; }
    html.dm .lpm-label { color: #94a3b8; }
    html.dm .lpm-input, html.dm .lpm-select, html.dm .lpm-textarea {
        background: #0f172a; border-color: #475569; color: #f1f5f9;
    }
    html.dm .lpm-divider { border-top-color: #334155; }
    html.dm .lpm-progress-bar { background: #334155; }
    html.dm .lpm-sub-item { background: #0f172a; border-color: #334155; }
    html.dm .lpm-sub-item.is-done { background: #052e16; border-color: #166534; }
    html.dm .lpm-sub-title { color: #f1f5f9; }
    html.dm .lpm-sub-item.is-done .lpm-sub-title { color: #86efac; }
    html.dm .lpm-sub-meta { color: #94a3b8; }
    html.dm .lpm-inline-box { background: #0f172a; border-color: #475569; }
    html.dm .lpm-btn-ghost { background: #334155; color: #e2e8f0; border-color: #475569; }
    html.dm .lpm-st-progress  { background: #1e3a8a; color: #bfdbfe; }
    html.dm .lpm-st-rework    { background: #7f1d1d; color: #fecaca; }
    html.dm .lpm-st-submitted { background: #78350f; color: #fde68a; }
    html.dm .lpm-st-accepted  { background: #14532d; color: #bbf7d0; }
    html.dm .lpm-overdue-pill { background: #7f1d1d; color: #fecaca; }
    html.dm .lpm-due-soon     { background: #78350f; color: #fde68a; }
    html.dm .lpm-due-ok       { background: #0c4a6e; color: #bae6fd; }
    html.dm .lpm-review-banner { background: #451a03; border-color: #d97706; }
    html.dm .lpm-review-banner-title { color: #fde68a; }
    html.dm .thread-content [data-lightpm-note="1"] {
        background: #1e293b !important;
        color: #f1f5f9 !important;
        border-color: #60a5fa !important;
    }
</style>

<div class="conv-sidebar-block" style="padding:0 10px;">
<div class="lpm-panel" id="lightpm-sidebar"
     data-conv-id="{{ (int)$conversation->id }}"
     data-orig-due="{{ $task->due_date ?? '' }}">
    <div class="lpm-head">
        <span>📋 {{ __('lightpm::messages.nav_label') }}</span>
        <span class="lpm-badge {{ $curMeta['cls'] }}">{{ $curMeta['label'] }}</span>
    </div>

    <div class="lpm-body">
        {{-- Prominent Top Review Banner when task is Submitted & current user can Accept (Creator/Admin) --}}
        @if($task->workflow_status === 'submitted' && $canAccept)
            <div class="lpm-review-banner">
                <div class="lpm-review-banner-title">🟡 {{ __('lightpm::messages.review_banner_title') }}</div>
                <div style="display:flex;flex-direction:column;gap:5px;">
                    <button type="button" id="lpm-accept-btn" class="lpm-btn lpm-btn-success lpm-btn-block">🏁 {{ __('lightpm::messages.btn_accept_close') }}</button>
                    <button type="button" id="lpm-toggle-rework" class="lpm-btn lpm-btn-danger lpm-btn-block">↩️ {{ __('lightpm::messages.btn_return_rework') }}</button>
                </div>
                <div id="lpm-rework-box" class="lpm-inline-box" style="display:none;">
                    <label class="lpm-label">{{ __('lightpm::messages.field_rework_reason') }}</label>
                    <textarea id="lpm-rework-comment" class="lpm-textarea" placeholder="{{ __('lightpm::messages.field_rework_ph') }}"></textarea>
                    <div style="margin-top:5px;display:flex;gap:5px;">
                        <button type="button" id="lpm-rework-confirm" class="lpm-btn lpm-btn-danger" style="flex:1;">{{ __('lightpm::messages.btn_send_rework') }}</button>
                        <button type="button" id="lpm-rework-cancel" class="lpm-btn lpm-btn-ghost">×</button>
                    </div>
                </div>
            </div>
        @endif

        {{-- Roles --}}
        <div class="lpm-row" style="line-height:1.5;">
            <div>🎯 <b>{{ __('lightpm::messages.role_creator') }}:</b> {{ $creatorName }}</div>
            <div>👑 <b>{{ __('lightpm::messages.role_lead') }}:</b> {{ $assigneeName }}</div>
            @if(!empty($task->due_date) && $task->workflow_status !== 'accepted')
                <div style="margin-top:3px;">
                    @if($overdueDays > 0)
                        <span class="lpm-overdue-pill">🔴 {{ __('lightpm::messages.st_overdue_days', ['days' => $overdueDays]) }}</span>
                    @elseif($daysLeft === 0)
                        <span class="lpm-due-soon">🟡 {{ __('lightpm::messages.st_due_today') }}</span>
                    @elseif($daysLeft !== null && $daysLeft <= 2)
                        <span class="lpm-due-soon">🟡 {{ __('lightpm::messages.st_days_left', ['days' => $daysLeft]) }}</span>
                    @else
                        <span class="lpm-due-ok">📅 {{ __('lightpm::messages.st_days_left', ['days' => $daysLeft]) }}</span>
                    @endif
                    @if((int)$task->reschedule_count > 0)
                        <span style="font-size:10.5px;color:#94a3b8;">({{ __('lightpm::messages.st_reschedules', ['count' => (int)$task->reschedule_count]) }})</span>
                    @endif
                </div>
            @elseif($task->workflow_status === 'accepted')
                <div style="margin-top:3px;">
                    @if($task->completed_on_time === 1)
                        <span class="lpm-badge lpm-st-accepted">✅ {{ __('lightpm::messages.st_accepted_on_time') }}</span>
                    @elseif($task->completed_on_time === 0)
                        <span class="lpm-badge lpm-st-rework">⚠️ {{ __('lightpm::messages.st_accepted_late') }}</span>
                    @endif
                </div>
            @endif
        </div>

        {{-- Deadline & Project --}}
        <div class="lpm-divider"></div>
        <div class="lpm-row">
            <label class="lpm-label" for="lpm-due-date">📅 {{ __('lightpm::messages.field_due_date') }}</label>
            <input type="date" id="lpm-due-date" class="lpm-input"
                   value="{{ $task->due_date ?? '' }}"
                   {{ $canEditMeta ? '' : 'disabled' }}>
            @if($canEditMeta)
                <div style="margin-top:4px;display:flex;gap:4px;">
                    <button type="button" class="lpm-btn lpm-btn-ghost lpm-btn-xs lpm-side-quick-due" data-days="0">{{ __('lightpm::messages.btn_today') }}</button>
                    <button type="button" class="lpm-btn lpm-btn-ghost lpm-btn-xs lpm-side-quick-due" data-days="3">{{ __('lightpm::messages.btn_plus_3d') }}</button>
                    <button type="button" class="lpm-btn lpm-btn-ghost lpm-btn-xs lpm-side-quick-due" data-days="7">{{ __('lightpm::messages.btn_plus_7d') }}</button>
                </div>
            @endif
        </div>

        @if($canEditMeta)
        <div class="lpm-row" id="lpm-reschedule-wrap" style="display:none;">
            <label class="lpm-label" for="lpm-reschedule-reason">{{ __('lightpm::messages.field_reschedule_rsn') }}</label>
            <input type="text" id="lpm-reschedule-reason" class="lpm-input" placeholder="{{ __('lightpm::messages.field_reschedule_ph') }}">
        </div>
        @endif

        <div class="lpm-row">
            <div style="display:flex;justify-content:space-between;align-items:center;">
                <label class="lpm-label" for="lpm-project-id" style="margin:0;">📁 {{ __('lightpm::messages.field_project') }}</label>
                @if($canEditMeta)
                    <a href="javascript:void(0)" id="lpm-toggle-new-proj" style="font-size:10.5px;">{{ __('lightpm::messages.btn_new_inline') }}</a>
                @endif
            </div>
            <select id="lpm-project-id" class="lpm-select" style="margin-top:2px;" {{ $canEditMeta ? '' : 'disabled' }}>
                <option value="">{{ __('lightpm::messages.opt_no_project') }}</option>
                @foreach($projects as $p)
                    <option value="{{ $p->id }}" {{ (int)$task->project_id === (int)$p->id ? 'selected' : '' }}>
                        {{ $p->code ? '[' . $p->code . '] ' : '' }}{{ $p->name }}
                    </option>
                @endforeach
            </select>
        </div>

        @if($canEditMeta)
        <div id="lpm-new-proj-box" class="lpm-inline-box" style="display:none;margin-bottom:7px;">
            <input type="text" id="lpm-new-proj-name" class="lpm-input" placeholder="{{ __('lightpm::messages.project_name_ph') }}" style="margin-bottom:4px;">
            <div style="display:flex;gap:4px;">
                <input type="text" id="lpm-new-proj-code" class="lpm-input" placeholder="{{ __('lightpm::messages.project_code_ph') }}" style="width:45%;">
                <button type="button" id="lpm-create-proj-btn" class="lpm-btn lpm-btn-primary lpm-btn-xs" style="width:55%;">{{ __('lightpm::messages.btn_create_short') }}</button>
            </div>
        </div>

        @if($isAdmin)
        <div class="lpm-row">
            <label class="lpm-label" for="lpm-creator-id">🎯 {{ __('lightpm::messages.field_change_creator') }}</label>
            <select id="lpm-creator-id" class="lpm-select">
                @foreach($users as $u)
                    <option value="{{ $u->id }}" {{ (int)$task->creator_user_id === (int)$u->id ? 'selected' : '' }}>
                        {{ trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) }}
                    </option>
                @endforeach
            </select>
        </div>
        @endif

        <div class="lpm-row">
            <button type="button" id="lpm-save-meta-btn" class="lpm-btn lpm-btn-primary lpm-btn-block">💾 {{ __('lightpm::messages.btn_save_meta') }}</button>
        </div>
        @endif

        {{-- Group Subtasks / Checklist --}}
        <div class="lpm-divider"></div>
        <div style="display:flex;justify-content:space-between;align-items:center;">
            <b>☑️ {{ __('lightpm::messages.checklist_title') }} ({{ $subDone }}/{{ $subTotal }})</b>
            @if($task->workflow_status !== 'accepted')
                <a href="javascript:void(0)" id="lpm-toggle-add-sub" style="font-size:11px;font-weight:600;">{{ __('lightpm::messages.btn_add_subtask') }}</a>
            @endif
        </div>

        @if($subTotal > 0)
            <div class="lpm-progress-bar">
                <div class="lpm-progress-fill" style="width:{{ $subPct }}%;"></div>
            </div>
        @endif

        @foreach($subtasks as $st)
            <div class="lpm-sub-item {{ $st->is_done ? 'is-done' : '' }}" data-sub-id="{{ $st->id }}">
                <div class="lpm-sub-title">{{ $st->is_done ? '✅ ' : '⬜ ' }}{{ $st->title }}</div>
                <div class="lpm-sub-meta">
                    @if($st->assignee_name) 👤 {{ $st->assignee_name }} @endif
                    @if($st->due_date) &nbsp;•&nbsp; 📅 {{ date('d.m', strtotime($st->due_date)) }} @endif
                    @if($st->linked_conversation_id && $st->linked_ticket_number)
                        &nbsp;•&nbsp; <a href="{{ route('conversations.view', ['id' => $st->linked_conversation_id]) }}" target="_blank"><b>#{{ $st->linked_ticket_number }}</b></a>
                    @endif
                </div>
                @if($st->is_done && $st->report_text)
                    <div style="font-size:10.5px;margin-top:3px;opacity:0.9;"><i>{{ __('lightpm::messages.subtask_report_label') }}: {{ mb_substr($st->report_text, 0, 120) }}{{ mb_strlen($st->report_text) > 120 ? '…' : '' }}</i></div>
                @endif
                @if($task->workflow_status !== 'accepted')
                    <div class="lpm-sub-actions">
                        @if(!$st->is_done)
                            <button type="button" class="lpm-btn lpm-btn-success lpm-btn-xs lpm-sub-complete-toggle" data-sub-id="{{ $st->id }}">✅ {{ __('lightpm::messages.btn_complete') }}</button>
                            @if(!$st->linked_conversation_id && $canEditMeta)
                                <button type="button" class="lpm-btn lpm-btn-ghost lpm-btn-xs lpm-sub-promote-btn" data-sub-id="{{ $st->id }}" title="{{ __('lightpm::messages.btn_promote_title') }}">↗️ {{ __('lightpm::messages.btn_promote') }}</button>
                            @endif
                        @else
                            <button type="button" class="lpm-btn lpm-btn-ghost lpm-btn-xs lpm-sub-reopen-btn" data-sub-id="{{ $st->id }}">↩️ {{ __('lightpm::messages.btn_reopen') }}</button>
                        @endif
                        @if($canEditMeta)
                            <button type="button" class="lpm-btn lpm-btn-ghost lpm-btn-xs lpm-sub-del-btn" data-sub-id="{{ $st->id }}" title="{{ __('lightpm::messages.btn_delete') }}">×</button>
                        @endif
                    </div>
                    <div class="lpm-inline-box lpm-sub-report-box" id="lpm-sub-report-{{ $st->id }}" style="display:none;">
                        <textarea class="lpm-textarea lpm-sub-report-text" placeholder="{{ __('lightpm::messages.subtask_report_ph') }}"></textarea>
                        <div style="margin-top:4px;display:flex;gap:4px;">
                            <button type="button" class="lpm-btn lpm-btn-success lpm-btn-xs lpm-sub-complete-confirm" data-sub-id="{{ $st->id }}">{{ __('lightpm::messages.btn_confirm') }}</button>
                            <button type="button" class="lpm-btn lpm-btn-ghost lpm-btn-xs lpm-sub-complete-cancel" data-sub-id="{{ $st->id }}">{{ __('lightpm::messages.btn_cancel') }}</button>
                        </div>
                    </div>
                @endif
            </div>
        @endforeach

        <div id="lpm-add-sub-box" class="lpm-inline-box" style="display:none;margin-top:5px;">
            <input type="text" id="lpm-sub-title" class="lpm-input" placeholder="{{ __('lightpm::messages.subtask_title_ph') }}" style="margin-bottom:4px;">
            <select id="lpm-sub-assignee" class="lpm-select" style="margin-bottom:4px;">
                <option value="">{{ __('lightpm::messages.subtask_assignee_opt') }}</option>
                @foreach($users as $u)
                    <option value="{{ $u->id }}">{{ trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) }}</option>
                @endforeach
            </select>
            <div style="display:flex;gap:4px;">
                <input type="date" id="lpm-sub-due" class="lpm-input" style="width:58%;">
                <button type="button" id="lpm-sub-add-confirm" class="lpm-btn lpm-btn-primary lpm-btn-xs" style="width:42%;">{{ __('lightpm::messages.btn_add_short') }}</button>
            </div>
        </div>

        {{-- Lifecycle Actions: Submit / Accept / Rework --}}
        <div class="lpm-divider"></div>

        @if($task->workflow_status !== 'accepted')
            <div class="lpm-row">
                <button type="button" id="lpm-toggle-submit" class="lpm-btn lpm-btn-warn lpm-btn-block">
                    📤 {{ $task->workflow_status === 'submitted' ? __('lightpm::messages.btn_update_report') : __('lightpm::messages.btn_submit') }}
                </button>
                <div id="lpm-submit-box" class="lpm-inline-box" style="display:none;">
                    @if($subTotal > 0 && $subDone < $subTotal)
                        <div style="color:#b45309;font-size:11px;margin-bottom:4px;font-weight:600;">
                            ⚠️ {{ __('lightpm::messages.warn_subtasks_open', ['done' => $subDone, 'total' => $subTotal]) }}
                        </div>
                    @endif
                    <label class="lpm-label">{{ __('lightpm::messages.field_final_report') }}</label>
                    <textarea id="lpm-submit-report" class="lpm-textarea" placeholder="{{ __('lightpm::messages.field_final_report_ph') }}">{{ $task->completion_report ?? '' }}</textarea>
                    <div style="margin-top:5px;display:flex;gap:5px;">
                        <button type="button" id="lpm-submit-confirm" class="lpm-btn lpm-btn-warn" style="flex:1;">{{ __('lightpm::messages.btn_send_review') }}</button>
                        <button type="button" id="lpm-submit-cancel" class="lpm-btn lpm-btn-ghost">×</button>
                    </div>
                </div>
            </div>

            @if($canAccept && $task->workflow_status !== 'submitted')
                <div class="lpm-row" style="display:flex;flex-direction:column;gap:5px;">
                    <button type="button" id="lpm-accept-btn" class="lpm-btn lpm-btn-success lpm-btn-block">🏁 {{ __('lightpm::messages.btn_accept_close') }}</button>
                    <button type="button" id="lpm-toggle-rework" class="lpm-btn lpm-btn-danger lpm-btn-block">↩️ {{ __('lightpm::messages.btn_return_rework') }}</button>
                </div>
                <div id="lpm-rework-box" class="lpm-inline-box" style="display:none;">
                    <label class="lpm-label">{{ __('lightpm::messages.field_rework_reason') }}</label>
                    <textarea id="lpm-rework-comment" class="lpm-textarea" placeholder="{{ __('lightpm::messages.field_rework_ph') }}"></textarea>
                    <div style="margin-top:5px;display:flex;gap:5px;">
                        <button type="button" id="lpm-rework-confirm" class="lpm-btn lpm-btn-danger" style="flex:1;">{{ __('lightpm::messages.btn_send_rework') }}</button>
                        <button type="button" id="lpm-rework-cancel" class="lpm-btn lpm-btn-ghost">×</button>
                    </div>
                </div>
            @elseif(!$canAccept)
                <div style="font-size:10.5px;color:#64748b;text-align:center;">
                    🔒 {{ __('lightpm::messages.lock_accept_hint', ['name' => $creatorName]) }}
                </div>
            @endif
        @else
            <div style="font-size:11px;color:#16a34a;font-weight:600;text-align:center;margin-bottom:5px;">
                🏁 {{ __('lightpm::messages.accepted_at_label', ['date' => $task->accepted_at ? date('d.m.Y H:i', strtotime($task->accepted_at)) : '']) }}
            </div>
            @if($canAccept)
                <button type="button" id="lpm-toggle-rework" class="lpm-btn lpm-btn-ghost lpm-btn-block">↩️ {{ __('lightpm::messages.btn_return_rework') }}</button>
                <div id="lpm-rework-box" class="lpm-inline-box" style="display:none;">
                    <label class="lpm-label">{{ __('lightpm::messages.field_rework_reason') }}</label>
                    <textarea id="lpm-rework-comment" class="lpm-textarea" placeholder="{{ __('lightpm::messages.field_rework_ph') }}"></textarea>
                    <div style="margin-top:5px;display:flex;gap:5px;">
                        <button type="button" id="lpm-rework-confirm" class="lpm-btn lpm-btn-danger" style="flex:1;">{{ __('lightpm::messages.btn_send_rework') }}</button>
                        <button type="button" id="lpm-rework-cancel" class="lpm-btn lpm-btn-ghost">×</button>
                    </div>
                </div>
            @endif
        @endif

        <div id="lpm-feedback" class="lpm-msg"></div>

        <div style="margin-top:7px;text-align:right;font-size:10.5px;">
            <a href="{{ route('lightpm.dashboard') }}">📊 {{ __('lightpm::messages.open_dashboard') }} ➔</a>
        </div>
    </div>
</div>
</div>

<script nonce="{{ \Helper::cspNonce() }}">
(function() {
    var root = document.getElementById('lightpm-sidebar');
    if (!root) return;
    var convId = root.getAttribute('data-conv-id');
    var origDue = root.getAttribute('data-orig-due') || '';
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '{{ csrf_token() }}';
    var fb = document.getElementById('lpm-feedback');
    var L = {!! json_encode($jsI18n, JSON_UNESCAPED_UNICODE) !!};

    function showMsg(text, isErr) {
        if (!fb) return;
        fb.className = 'lpm-msg ' + (isErr ? 'lpm-msg-err' : 'lpm-msg-ok');
        fb.textContent = text;
    }

    function postJson(url, payload, onOk) {
        showMsg(L.saving, false);
        fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify(payload || {})
        })
        .then(function(r) { return r.json().then(function(d) { return { ok: r.ok, data: d }; }); })
        .then(function(res) {
            if (!res.ok || (res.data && res.data.status === 'error')) {
                showMsg((res.data && res.data.message) || L.req_error, true);
                return;
            }
            if (onOk) { onOk(res.data); } else { window.location.reload(); }
        })
        .catch(function() { showMsg(L.net_error, true); });
    }

    var dueInput = document.getElementById('lpm-due-date');
    var rescWrap = document.getElementById('lpm-reschedule-wrap');
    function checkRescVisibility() {
        if (!dueInput || !rescWrap) return;
        if (origDue && dueInput.value && dueInput.value !== origDue) {
            rescWrap.style.display = 'block';
        } else {
            rescWrap.style.display = 'none';
        }
    }
    if (dueInput && rescWrap) {
        dueInput.addEventListener('change', checkRescVisibility);
    }
    var qBtns = root.querySelectorAll('.lpm-side-quick-due');
    for (var qi = 0; qi < qBtns.length; qi++) {
        qBtns[qi].addEventListener('click', function() {
            if (!dueInput) return;
            var d = new Date();
            d.setDate(d.getDate() + parseInt(this.getAttribute('data-days') || '0', 10));
            dueInput.value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            checkRescVisibility();
        });
    }

    var saveBtn = document.getElementById('lpm-save-meta-btn');
    if (saveBtn) {
        saveBtn.addEventListener('click', function() {
            var payload = {
                due_date: dueInput ? dueInput.value : '',
                reschedule_reason: (document.getElementById('lpm-reschedule-reason') || {}).value || '',
                project_id: (document.getElementById('lpm-project-id') || {}).value || ''
            };
            var cr = document.getElementById('lpm-creator-id');
            if (cr) payload.creator_user_id = cr.value;
            postJson('/lightpm/tasks/' + convId + '/save', payload);
        });
    }

    var toggleNewProj = document.getElementById('lpm-toggle-new-proj');
    var newProjBox = document.getElementById('lpm-new-proj-box');
    if (toggleNewProj && newProjBox) {
        toggleNewProj.addEventListener('click', function() {
            newProjBox.style.display = (newProjBox.style.display === 'none') ? 'block' : 'none';
        });
    }
    var createProjBtn = document.getElementById('lpm-create-proj-btn');
    if (createProjBtn) {
        createProjBtn.addEventListener('click', function() {
            var name = (document.getElementById('lpm-new-proj-name') || {}).value || '';
            var code = (document.getElementById('lpm-new-proj-code') || {}).value || '';
            postJson('/lightpm/projects', { name: name, code: code }, function(d) {
                var sel = document.getElementById('lpm-project-id');
                if (sel && d.id) {
                    var opt = document.createElement('option');
                    opt.value = d.id;
                    opt.text = (code ? '[' + code.toUpperCase() + '] ' : '') + d.name;
                    opt.selected = true;
                    sel.appendChild(opt);
                    newProjBox.style.display = 'none';
                    showMsg(L.proj_created, false);
                }
            });
        });
    }

    var toggleSub = document.getElementById('lpm-toggle-add-sub');
    var subBox = document.getElementById('lpm-add-sub-box');
    if (toggleSub && subBox) {
        toggleSub.addEventListener('click', function() {
            subBox.style.display = (subBox.style.display === 'none') ? 'block' : 'none';
        });
    }
    var subAddBtn = document.getElementById('lpm-sub-add-confirm');
    if (subAddBtn) {
        subAddBtn.addEventListener('click', function() {
            postJson('/lightpm/tasks/' + convId + '/subtasks', {
                title: (document.getElementById('lpm-sub-title') || {}).value || '',
                assignee_user_id: (document.getElementById('lpm-sub-assignee') || {}).value || '',
                due_date: (document.getElementById('lpm-sub-due') || {}).value || ''
            });
        });
    }

    root.addEventListener('click', function(ev) {
        var t = ev.target;
        if (!t || !t.classList) return;
        var sid = t.getAttribute('data-sub-id');
        if (t.classList.contains('lpm-sub-complete-toggle')) {
            var box = document.getElementById('lpm-sub-report-' + sid);
            if (box) box.style.display = (box.style.display === 'none') ? 'block' : 'none';
        } else if (t.classList.contains('lpm-sub-complete-cancel')) {
            var box2 = document.getElementById('lpm-sub-report-' + sid);
            if (box2) box2.style.display = 'none';
        } else if (t.classList.contains('lpm-sub-complete-confirm')) {
            var box3 = document.getElementById('lpm-sub-report-' + sid);
            var txt = box3 ? (box3.querySelector('.lpm-sub-report-text') || {}).value : '';
            postJson('/lightpm/subtasks/' + sid + '/complete', { report_text: txt });
        } else if (t.classList.contains('lpm-sub-reopen-btn')) {
            postJson('/lightpm/subtasks/' + sid + '/reopen', {});
        } else if (t.classList.contains('lpm-sub-del-btn')) {
            if (confirm(L.confirm_del_sub)) {
                postJson('/lightpm/subtasks/' + sid + '/delete', {});
            }
        } else if (t.classList.contains('lpm-sub-promote-btn')) {
            if (confirm(L.confirm_promote)) {
                postJson('/lightpm/subtasks/' + sid + '/promote', {});
            }
        }
    });

    var toggleSubmit = document.getElementById('lpm-toggle-submit');
    var submitBox = document.getElementById('lpm-submit-box');
    if (toggleSubmit && submitBox) {
        toggleSubmit.addEventListener('click', function() {
            submitBox.style.display = (submitBox.style.display === 'none') ? 'block' : 'none';
        });
    }
    var submitCancel = document.getElementById('lpm-submit-cancel');
    if (submitCancel && submitBox) {
        submitCancel.addEventListener('click', function() { submitBox.style.display = 'none'; });
    }
    var submitConfirm = document.getElementById('lpm-submit-confirm');
    if (submitConfirm) {
        submitConfirm.addEventListener('click', function() {
            var rep = (document.getElementById('lpm-submit-report') || {}).value || '';
            postJson('/lightpm/tasks/' + convId + '/submit', { report_text: rep });
        });
    }

    var acceptBtn = document.getElementById('lpm-accept-btn');
    if (acceptBtn) {
        acceptBtn.addEventListener('click', function() {
            if (!confirm(L.confirm_accept)) return;
            postJson('/lightpm/tasks/' + convId + '/accept', {});
        });
    }

    var toggleRework = document.getElementById('lpm-toggle-rework');
    var reworkBox = document.getElementById('lpm-rework-box');
    if (toggleRework && reworkBox) {
        toggleRework.addEventListener('click', function() {
            reworkBox.style.display = (reworkBox.style.display === 'none') ? 'block' : 'none';
        });
    }
    var reworkCancel = document.getElementById('lpm-rework-cancel');
    if (reworkCancel && reworkBox) {
        reworkCancel.addEventListener('click', function() { reworkBox.style.display = 'none'; });
    }
    var reworkConfirm = document.getElementById('lpm-rework-confirm');
    if (reworkConfirm) {
        reworkConfirm.addEventListener('click', function() {
            var cmt = (document.getElementById('lpm-rework-comment') || {}).value || '';
            postJson('/lightpm/tasks/' + convId + '/rework', { comment: cmt });
        });
    }
})();
</script>
