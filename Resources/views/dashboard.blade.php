@extends('layouts.app')

@section('title', __('lightpm::messages.app_title'))

@section('content')
@php
    $projStatuses = [
        'active'    => __('lightpm::messages.proj_status_active'),
        'on_hold'   => __('lightpm::messages.proj_status_on_hold'),
        'completed' => __('lightpm::messages.proj_status_completed'),
        'archived'  => __('lightpm::messages.proj_status_archived'),
    ];
    $jsI18n = [
        'saving'    => __('lightpm::messages.msg_saving'),
        'net_error' => __('lightpm::messages.msg_net_error'),
        'req_error' => __('lightpm::messages.msg_req_error'),
    ];
@endphp

<style nonce="{{ \Helper::cspNonce() }}">
    .lpm-page { max-width: 1280px; min-height: calc(100vh - 140px); margin: 18px auto 40px; padding: 0 18px; }
    .lpm-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
    .lpm-title { font-size: 22px; font-weight: 700; margin: 0; }
    .lpm-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 18px; }
    .lpm-kpi { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; }
    .lpm-kpi-num { font-size: 24px; font-weight: 800; line-height: 1.1; }
    .lpm-kpi-lbl { font-size: 12px; color: #64748b; margin-top: 3px; }

    .lpm-tabs { display: flex; gap: 6px; border-bottom: 2px solid #e2e8f0; margin-bottom: 16px; }
    .lpm-tab { padding: 8px 14px; font-weight: 600; color: #475569; text-decoration: none !important; border-bottom: 2px solid transparent; margin-bottom: -2px; }
    .lpm-tab.active { color: #2563eb; border-bottom-color: #2563eb; }

    .lpm-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 16px; margin-bottom: 16px; }
    .lpm-filters { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 14px; }
    .lpm-pill { padding: 5px 11px; border-radius: 16px; border: 1px solid #cbd5e1; background: #f8fafc; color: #334155; font-size: 12px; font-weight: 600; text-decoration: none !important; }
    .lpm-pill.active { background: #2563eb; border-color: #2563eb; color: #fff; }

    .lpm-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .lpm-table th { text-align: left; padding: 8px 10px; border-bottom: 2px solid #e2e8f0; color: #475569; font-size: 12px; }
    .lpm-table td { padding: 9px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    .lpm-table tr:hover td { background: #f8fafc; }

    .lpm-proj-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 14px; }
    .lpm-proj-card { background: #fff; border: 1px solid #e2e8f0; border-top: 4px solid #2563eb; border-radius: 8px; padding: 14px; }
    .lpm-bar { height: 8px; background: #e2e8f0; border-radius: 5px; overflow: hidden; margin: 8px 0; }
    .lpm-bar-fill { height: 100%; background: #16a34a; }
    .lpm-tag { display: inline-block; padding: 2px 7px; border-radius: 10px; font-size: 11px; font-weight: 700; }

    /* Dark Mode (html.dm) */
    html.dm .lpm-kpi, html.dm .lpm-card, html.dm .lpm-proj-card { background: #1e293b; border-color: #334155; color: #e2e8f0; }
    html.dm .lpm-kpi-lbl, html.dm .lpm-table th { color: #94a3b8; }
    html.dm .lpm-tabs { border-bottom-color: #334155; }
    html.dm .lpm-tab { color: #94a3b8; }
    html.dm .lpm-tab.active { color: #60a5fa; border-bottom-color: #60a5fa; }
    html.dm .lpm-pill { background: #0f172a; border-color: #475569; color: #cbd5e1; }
    html.dm .lpm-pill.active { background: #2563eb; border-color: #2563eb; color: #fff; }
    html.dm .lpm-table th { border-bottom-color: #334155; }
    html.dm .lpm-table td { border-bottom-color: #334155; }
    html.dm .lpm-table tr:hover td { background: #0f172a; }
    html.dm .lpm-bar { background: #334155; }
</style>

<div class="lpm-page">
    <div class="lpm-top">
        <h1 class="lpm-title">📋 {{ __('lightpm::messages.app_title') }}</h1>
        <div style="display:flex;flex-wrap:wrap;gap:8px;">
            @php
                $newTaskParams = ['id' => $primaryMailboxId];
                if ($filterProject !== '' && ctype_digit($filterProject)) {
                    $newTaskParams['project_id'] = (int)$filterProject;
                }
            @endphp
            <a href="{{ route('conversations.create', $newTaskParams) }}" class="btn btn-primary btn-sm">
                ➕ {{ __('lightpm::messages.btn_new_task') }}
            </a>
            <a href="{{ route('lightpm.dashboard', ['tab' => 'projects']) }}" class="btn btn-default btn-sm">
                📁 + {{ __('lightpm::messages.btn_new_project') }}
            </a>
            <a href="{{ route('mailboxes.view', ['id' => $primaryMailboxId]) }}" class="btn btn-default btn-sm">
                📥 {{ __('lightpm::messages.btn_tasks_mailbox') }}
            </a>
        </div>
    </div>

    {{-- KPI Cards --}}
    <div class="lpm-kpi-grid">
        <a href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'open']) }}" class="lpm-kpi" style="text-decoration:none;color:inherit;">
            <div class="lpm-kpi-num" style="color:#2563eb;">{{ (int)($stats->open_cnt ?? 0) }}</div>
            <div class="lpm-kpi-lbl">⏳ {{ __('lightpm::messages.kpi_open') }}</div>
        </a>
        <a href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'overdue']) }}" class="lpm-kpi" style="text-decoration:none;color:inherit;">
            <div class="lpm-kpi-num" style="color:#dc2626;">{{ (int)($stats->overdue_cnt ?? 0) }}</div>
            <div class="lpm-kpi-lbl">🔴 {{ __('lightpm::messages.kpi_overdue') }}</div>
        </a>
        <a href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'submitted']) }}" class="lpm-kpi" style="text-decoration:none;color:inherit;">
            <div class="lpm-kpi-num" style="color:#d97706;">{{ (int)($stats->submitted_cnt ?? 0) }}</div>
            <div class="lpm-kpi-lbl">🟡 {{ __('lightpm::messages.kpi_submitted') }}</div>
        </a>
        <a href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'accepted']) }}" class="lpm-kpi" style="text-decoration:none;color:inherit;">
            <div class="lpm-kpi-num" style="color:#16a34a;">{{ (int)($stats->accepted_7d ?? 0) }}</div>
            <div class="lpm-kpi-lbl">✅ {{ __('lightpm::messages.kpi_accepted_7d') }}</div>
        </a>
    </div>

    {{-- Navigation Tabs --}}
    <div class="lpm-tabs">
        <a class="lpm-tab {{ $tab === 'tasks' ? 'active' : '' }}" href="{{ route('lightpm.dashboard', ['tab' => 'tasks']) }}">📋 {{ __('lightpm::messages.tab_tasks') }}</a>
        <a class="lpm-tab {{ $tab === 'projects' ? 'active' : '' }}" href="{{ route('lightpm.dashboard', ['tab' => 'projects']) }}">📁 {{ __('lightpm::messages.tab_projects') }} ({{ count($projects) }})</a>
        @if($isAdmin)
            <a class="lpm-tab {{ $tab === 'settings' ? 'active' : '' }}" href="{{ route('lightpm.dashboard', ['tab' => 'settings']) }}">⚙️ {{ __('lightpm::messages.tab_settings') }}</a>
        @endif
    </div>

    {{-- TAB 1: TASK REGISTRY --}}
    @if($tab === 'tasks')
        <div class="lpm-card">
            <div class="lpm-filters">
                <a class="lpm-pill {{ $filterStatus === 'open' && !$filterScope ? 'active' : '' }}" href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'open']) }}">{{ __('lightpm::messages.filter_all_open') }}</a>
                <a class="lpm-pill {{ $filterStatus === 'overdue' ? 'active' : '' }}" href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'overdue']) }}">🔴 {{ __('lightpm::messages.filter_overdue') }}</a>
                <a class="lpm-pill {{ $filterStatus === 'submitted' ? 'active' : '' }}" href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'submitted']) }}">🟡 {{ __('lightpm::messages.filter_submitted') }}</a>
                <a class="lpm-pill {{ $filterStatus === 'accepted' ? 'active' : '' }}" href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'accepted']) }}">✅ {{ __('lightpm::messages.filter_accepted') }}</a>
                <a class="lpm-pill {{ $filterScope === 'mine' ? 'active' : '' }}" href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'open', 'scope' => 'mine']) }}">👤 {{ __('lightpm::messages.filter_mine') }}</a>
                <a class="lpm-pill {{ $filterScope === 'created' ? 'active' : '' }}" href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'open', 'scope' => 'created']) }}">🎯 {{ __('lightpm::messages.filter_created_by_me') }}</a>

                <form method="GET" action="{{ route('lightpm.dashboard') }}" id="lpm-filter-form" style="display:flex;gap:6px;margin-left:auto;">
                    <input type="hidden" name="tab" value="tasks">
                    <input type="hidden" name="status" value="{{ $filterStatus }}">
                    <select name="project_id" class="form-control input-sm lpm-auto-submit">
                        <option value="">{{ __('lightpm::messages.filter_all_projects') }}</option>
                        <option value="none" {{ $filterProject === 'none' ? 'selected' : '' }}>{{ __('lightpm::messages.filter_no_project') }}</option>
                        @foreach($projects as $p)
                            <option value="{{ $p->id }}" {{ $filterProject == (string)$p->id ? 'selected' : '' }}>{{ $p->name }}</option>
                        @endforeach
                    </select>
                    <select name="assignee_id" class="form-control input-sm lpm-auto-submit">
                        <option value="">{{ __('lightpm::messages.filter_all_assignees') }}</option>
                        @foreach($users as $u)
                            <option value="{{ $u->id }}" {{ $filterAssignee == (string)$u->id ? 'selected' : '' }}>{{ trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) }}</option>
                        @endforeach
                    </select>
                </form>
            </div>

            @if(count($tasks) === 0)
                <div style="padding:28px;text-align:center;color:#64748b;">
                    {{ __('lightpm::messages.empty_tasks') }}
                </div>
            @else
                <div style="overflow-x:auto;">
                    <table class="lpm-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>{{ __('lightpm::messages.col_task') }}</th>
                                <th>{{ __('lightpm::messages.col_project') }}</th>
                                <th>{{ __('lightpm::messages.col_creator') }}</th>
                                <th>{{ __('lightpm::messages.col_lead_assignee') }}</th>
                                <th>{{ __('lightpm::messages.col_checklist') }}</th>
                                <th>{{ __('lightpm::messages.col_due_date') }}</th>
                                <th>{{ __('lightpm::messages.col_status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($tasks as $t)
                                @php
                                    $isOverdue = ($t->workflow_status !== 'accepted' && !empty($t->due_date) && $t->due_date < date('Y-m-d'));
                                    $stLabels = [
                                        'in_progress' => [__('lightpm::messages.st_in_progress'), '#dbeafe', '#1e40af'],
                                        'rework'      => [__('lightpm::messages.st_rework'),      '#fee2e2', '#991b1b'],
                                        'submitted'   => [__('lightpm::messages.st_submitted'),   '#fef3c7', '#92400e'],
                                        'accepted'    => [__('lightpm::messages.st_accepted'),    '#dcfce7', '#166534'],
                                    ];
                                    $st = $stLabels[$t->workflow_status] ?? $stLabels['in_progress'];
                                @endphp
                                <tr>
                                    <td><a href="{{ route('conversations.view', ['id' => $t->conversation_id]) }}"><b>#{{ $t->ticket_number }}</b></a></td>
                                    <td><a href="{{ route('conversations.view', ['id' => $t->conversation_id]) }}">{{ $t->subject }}</a></td>
                                    <td>
                                        @if($t->project_name)
                                            <span class="lpm-tag" style="background:{{ $t->project_color ?: '#2563eb' }}20;color:{{ $t->project_color ?: '#2563eb' }};">
                                                {{ $t->project_code ? $t->project_code . ' · ' : '' }}{{ $t->project_name }}
                                            </span>
                                        @else
                                            <span style="color:#94a3b8;font-size:11.5px;">{{ __('lightpm::messages.one_off_task') }}</span>
                                        @endif
                                    </td>
                                    <td>{{ $t->creator_name ?: '—' }}</td>
                                    <td>{{ $t->assignee_name ?: '—' }}</td>
                                    <td>
                                        @if((int)$t->subtasks_total > 0)
                                            <b>{{ (int)$t->subtasks_done }}/{{ (int)$t->subtasks_total }}</b>
                                        @else
                                            <span style="color:#94a3b8;">—</span>
                                        @endif
                                    </td>
                                    <td style="white-space:nowrap;">
                                        @if($t->due_date)
                                            <span style="{{ $isOverdue ? 'color:#dc2626;font-weight:700;' : '' }}">
                                                {{ date('d.m.Y', strtotime($t->due_date)) }}
                                                @if($isOverdue) 🔴 @endif
                                            </span>
                                        @else
                                            <span style="color:#94a3b8;">{{ __('lightpm::messages.no_due_date') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="lpm-tag" style="background:{{ $st[1] }};color:{{ $st[2] }};">{{ $st[0] }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    {{-- TAB 2: PROJECTS (LIGHTWEIGHT PORTFOLIOS) --}}
    @elseif($tab === 'projects')
        <div class="lpm-card">
            <h4 style="margin-top:0;font-weight:700;">➕ {{ __('lightpm::messages.create_project_title') }}</h4>
            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;">
                <div style="flex:2;min-width:200px;">
                    <label style="font-size:11.5px;">{{ __('lightpm::messages.project_name') }}</label>
                    <input type="text" id="lpm-p-name" class="form-control input-sm" placeholder="{{ __('lightpm::messages.project_name_ph') }}">
                </div>
                <div style="width:110px;">
                    <label style="font-size:11.5px;">{{ __('lightpm::messages.project_code') }}</label>
                    <input type="text" id="lpm-p-code" class="form-control input-sm" placeholder="{{ __('lightpm::messages.project_code_ph') }}">
                </div>
                <div style="width:150px;">
                    <label style="font-size:11.5px;">{{ __('lightpm::messages.project_target_date') }}</label>
                    <input type="date" id="lpm-p-date" class="form-control input-sm">
                </div>
                <div style="width:70px;">
                    <label style="font-size:11.5px;">{{ __('lightpm::messages.project_color') }}</label>
                    <input type="color" id="lpm-p-color" class="form-control input-sm" value="#2563eb" style="padding:2px;">
                </div>
                <button type="button" id="lpm-p-create-btn" class="btn btn-primary btn-sm">{{ __('lightpm::messages.btn_create_project') }}</button>
            </div>
            <div id="lpm-p-msg" style="margin-top:6px;font-size:12px;font-weight:600;"></div>
        </div>

        <div class="lpm-proj-grid">
            @foreach($projects as $p)
                @php
                    $tot = (int)$p->tasks_total;
                    $acc = (int)$p->tasks_accepted;
                    $pct = $tot > 0 ? (int)round($acc * 100 / $tot) : 0;
                @endphp
                <div class="lpm-proj-card" style="border-top-color:{{ $p->color ?: '#2563eb' }};">
                    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:6px;">
                        <div>
                            @if($p->code)<span class="lpm-tag" style="background:{{ $p->color }}20;color:{{ $p->color }};">{{ $p->code }}</span> @endif
                            <b style="font-size:14px;">{{ $p->name }}</b>
                        </div>
                        <span style="font-size:11px;color:#64748b;">{{ $projStatuses[$p->status] ?? $p->status }}</span>
                    </div>
                    <div class="lpm-bar"><div class="lpm-bar-fill" style="width:{{ $pct }}%;background:{{ $p->color ?: '#16a34a' }};"></div></div>
                    <div style="display:flex;justify-content:space-between;font-size:12px;">
                        <span>{{ __('lightpm::messages.project_done_ratio') }}: <b>{{ $acc }} / {{ $tot }}</b> ({{ $pct }}%)</span>
                        @if((int)$p->tasks_overdue > 0)
                            <span style="color:#dc2626;font-weight:700;">🔴 {{ __('lightpm::messages.project_overdue') }}: {{ (int)$p->tasks_overdue }}</span>
                        @endif
                    </div>
                    <div style="font-size:11.5px;color:#64748b;margin-top:6px;">
                        @if($p->owner_name) 👤 {{ $p->owner_name }} @endif
                        @if($p->target_date) &nbsp;•&nbsp; 📅 {{ __('lightpm::messages.project_due_prefix') }} {{ date('d.m.Y', strtotime($p->target_date)) }} @endif
                    </div>
                    <div style="margin-top:10px;display:flex;flex-wrap:wrap;gap:6px;">
                        <a href="{{ route('lightpm.dashboard', ['tab' => 'tasks', 'status' => 'all', 'project_id' => $p->id]) }}" class="btn btn-default btn-xs">{{ __('lightpm::messages.btn_open_proj_tasks') }} ➔</a>
                        <a href="{{ route('conversations.create', ['id' => $primaryMailboxId, 'project_id' => $p->id]) }}" class="btn btn-primary btn-xs">➕ {{ __('lightpm::messages.btn_add_task_to_proj') }}</a>
                        <button type="button" class="btn btn-default btn-xs lpm-p-edit-toggle" data-pid="{{ $p->id }}">✏️ {{ __('lightpm::messages.btn_edit_project') }}</button>
                    </div>
                    <div class="lpm-p-edit-box" id="lpm-p-edit-{{ $p->id }}" style="display:none;margin-top:10px;padding-top:10px;border-top:1px dashed #cbd5e1;">
                        <div style="margin-bottom:6px;">
                            <label style="font-size:11px;margin:0;">{{ __('lightpm::messages.project_name') }}</label>
                            <input type="text" class="form-control input-sm lpm-pe-name" value="{{ $p->name }}">
                        </div>
                        <div style="display:flex;gap:6px;margin-bottom:6px;">
                            <div style="width:35%;">
                                <label style="font-size:11px;margin:0;">{{ __('lightpm::messages.project_code') }}</label>
                                <input type="text" class="form-control input-sm lpm-pe-code" value="{{ $p->code ?? '' }}">
                            </div>
                            <div style="width:45%;">
                                <label style="font-size:11px;margin:0;">{{ __('lightpm::messages.project_target_date') }}</label>
                                <input type="date" class="form-control input-sm lpm-pe-date" value="{{ $p->target_date ?? '' }}">
                            </div>
                            <div style="width:20%;">
                                <label style="font-size:11px;margin:0;">{{ __('lightpm::messages.project_color') }}</label>
                                <input type="color" class="form-control input-sm lpm-pe-color" value="{{ $p->color ?: '#2563eb' }}" style="padding:2px;">
                            </div>
                        </div>
                        <div style="display:flex;gap:6px;align-items:center;">
                            <select class="form-control input-sm lpm-pe-status" style="flex:1;">
                                @foreach($projStatuses as $sk => $sl)
                                    <option value="{{ $sk }}" {{ $p->status === $sk ? 'selected' : '' }}>{{ $sl }}</option>
                                @endforeach
                            </select>
                            <button type="button" class="btn btn-success btn-xs lpm-p-edit-save" data-pid="{{ $p->id }}">💾 {{ __('lightpm::messages.btn_save_short') }}</button>
                            <button type="button" class="btn btn-default btn-xs lpm-p-edit-cancel" data-pid="{{ $p->id }}">×</button>
                        </div>
                        <div class="lpm-pe-msg" style="margin-top:4px;font-size:11px;font-weight:600;"></div>
                    </div>
                </div>
            @endforeach
        </div>

    {{-- TAB 3: ADMIN SETTINGS --}}
    @elseif($tab === 'settings' && $isAdmin)
        <div class="lpm-card">
            <h4 style="margin-top:0;font-weight:700;">⚙️ {{ __('lightpm::messages.settings_title') }}</h4>
            <p style="font-size:12.5px;color:#64748b;">
                {{ __('lightpm::messages.settings_desc') }}
            </p>
            <table class="lpm-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>{{ __('lightpm::messages.col_mailbox') }}</th>
                        <th>Email</th>
                        <th>{{ __('lightpm::messages.col_enable_lightpm') }}</th>
                        <th>{{ __('lightpm::messages.col_virtual_no_imap') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($mailboxes as $mb)
                        <tr>
                            <td>{{ $mb->id }}</td>
                            <td><b>{{ $mb->name }}</b></td>
                            <td><code>{{ $mb->email }}</code></td>
                            <td>
                                <input type="checkbox" class="lpm-set-mb" value="{{ $mb->id }}" {{ in_array((int)$mb->id, $enabledMailboxIds, true) ? 'checked' : '' }}>
                            </td>
                            <td>
                                <input type="checkbox" class="lpm-set-vmb" value="{{ $mb->id }}" {{ in_array((int)$mb->id, $virtualMailboxIds, true) ? 'checked' : '' }}>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div style="margin-top:14px;padding:10px 12px;border:1px solid #e2e8f0;border-radius:6px;">
                <label style="display:flex;align-items:center;gap:8px;margin:0;cursor:pointer;font-weight:600;font-size:13px;">
                    <input type="checkbox" id="lpm-set-require-due" {{ !empty($requireDueDate) ? 'checked' : '' }}>
                    <span>📅 {{ __('lightpm::messages.setting_require_due') }}</span>
                </label>
            </div>
            <div style="margin-top:12px;">
                <button type="button" id="lpm-save-settings-btn" class="btn btn-primary btn-sm">💾 {{ __('lightpm::messages.btn_save_settings') }}</button>
                <span id="lpm-set-msg" style="margin-left:10px;font-weight:600;font-size:12px;"></span>
            </div>
        </div>
    @endif
</div>

<script nonce="{{ \Helper::cspNonce() }}">
(function() {
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '{{ csrf_token() }}';
    var L = {!! json_encode($jsI18n, JSON_UNESCAPED_UNICODE) !!};

    // Auto-submit filter dropdowns without inline onchange (strict CSP compliant)
    var selects = document.querySelectorAll('.lpm-auto-submit');
    for (var i = 0; i < selects.length; i++) {
        selects[i].addEventListener('change', function() {
            var form = document.getElementById('lpm-filter-form');
            if (form) form.submit();
        });
    }

    var createBtn = document.getElementById('lpm-p-create-btn');
    if (createBtn) {
        createBtn.addEventListener('click', function() {
            var msg = document.getElementById('lpm-p-msg');
            msg.style.color = '#2563eb';
            msg.textContent = L.saving;
            fetch('/lightpm/projects', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({
                    name: document.getElementById('lpm-p-name').value,
                    code: document.getElementById('lpm-p-code').value,
                    target_date: document.getElementById('lpm-p-date').value,
                    color: document.getElementById('lpm-p-color').value
                })
            })
            .then(function(r) { return r.json().then(function(d) { return { ok: r.ok, data: d }; }); })
            .then(function(res) {
                if (!res.ok || (res.data && res.data.status === 'error')) {
                    msg.style.color = '#dc2626';
                    msg.textContent = (res.data && res.data.message) || L.req_error;
                } else {
                    window.location.reload();
                }
            })
            .catch(function() {
                msg.style.color = '#dc2626';
                msg.textContent = L.net_error;
            });
        });
    }

    // Inline project editing (Name, Code, Target Date, Color, Status)
    document.addEventListener('click', function(ev) {
        var t = ev.target;
        if (!t || !t.classList) return;
        var pid = t.getAttribute('data-pid');
        if (t.classList.contains('lpm-p-edit-toggle')) {
            var box = document.getElementById('lpm-p-edit-' + pid);
            if (box) box.style.display = (box.style.display === 'none') ? 'block' : 'none';
        } else if (t.classList.contains('lpm-p-edit-cancel')) {
            var box2 = document.getElementById('lpm-p-edit-' + pid);
            if (box2) box2.style.display = 'none';
        } else if (t.classList.contains('lpm-p-edit-save')) {
            var box3 = document.getElementById('lpm-p-edit-' + pid);
            if (!box3) return;
            var msgEl = box3.querySelector('.lpm-pe-msg');
            if (msgEl) { msgEl.style.color = '#2563eb'; msgEl.textContent = L.saving; }
            fetch('/lightpm/projects/' + pid, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({
                    name: box3.querySelector('.lpm-pe-name').value,
                    code: box3.querySelector('.lpm-pe-code').value,
                    target_date: box3.querySelector('.lpm-pe-date').value,
                    color: box3.querySelector('.lpm-pe-color').value,
                    status: box3.querySelector('.lpm-pe-status').value
                })
            })
            .then(function(r) { return r.json().then(function(d) { return { ok: r.ok, data: d }; }); })
            .then(function(res) {
                if (!res.ok || (res.data && res.data.status === 'error')) {
                    if (msgEl) { msgEl.style.color = '#dc2626'; msgEl.textContent = (res.data && res.data.message) || L.req_error; }
                } else {
                    window.location.reload();
                }
            })
            .catch(function() {
                if (msgEl) { msgEl.style.color = '#dc2626'; msgEl.textContent = L.net_error; }
            });
        }
    });

    var saveSetBtn = document.getElementById('lpm-save-settings-btn');
    if (saveSetBtn) {
        saveSetBtn.addEventListener('click', function() {
            var mbs = Array.prototype.map.call(document.querySelectorAll('.lpm-set-mb:checked'), function(el) { return parseInt(el.value, 10); });
            var vmbs = Array.prototype.map.call(document.querySelectorAll('.lpm-set-vmb:checked'), function(el) { return parseInt(el.value, 10); });
            var reqDue = !!(document.getElementById('lpm-set-require-due') && document.getElementById('lpm-set-require-due').checked);
            var msg = document.getElementById('lpm-set-msg');
            msg.style.color = '#2563eb';
            msg.textContent = L.saving;
            fetch('/lightpm/settings', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ mailbox_ids: mbs, virtual_mailbox_ids: vmbs, require_due_date: reqDue })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                msg.style.color = d.status === 'success' ? '#16a34a' : '#dc2626';
                msg.textContent = d.message || 'OK';
            })
            .catch(function() {
                msg.style.color = '#dc2626';
                msg.textContent = L.net_error;
            });
        });
    }
})();
</script>
@endsection
