{{-- LightPM fields inside New Conversation form (Project + Due Date + Quick Dates + Auto-Internal 💬) --}}
<div class="form-group">
    <label for="lightpm_project_id" class="col-sm-2 control-label">📁 {{ __('lightpm::messages.col_project') }}</label>
    <div class="col-sm-4">
        <select name="lightpm_project_id" id="lightpm_project_id" class="form-control">
            <option value="">{{ __('lightpm::messages.opt_no_project') }}</option>
            @foreach($projects as $p)
                <option value="{{ $p->id }}" {{ (int)$selectedProjectId === (int)$p->id ? 'selected' : '' }}>
                    {{ $p->code ? '[' . $p->code . '] ' : '' }}{{ $p->name }}
                </option>
            @endforeach
        </select>
    </div>
    <label for="lightpm_due_date" class="col-sm-2 control-label">
        📅 {{ __('lightpm::messages.field_due_date') }}@if(!empty($requireDueDate)) <span style="color:#dc2626;">*</span>@endif
    </label>
    <div class="col-sm-4">
        <input type="date" name="lightpm_due_date" id="lightpm_due_date" class="form-control" value="" {{ !empty($requireDueDate) ? 'required' : '' }}>
        <div style="margin-top:4px;display:flex;gap:4px;">
            <button type="button" class="btn btn-default btn-xs lpm-quick-due" data-days="0">{{ __('lightpm::messages.btn_today') }}</button>
            <button type="button" class="btn btn-default btn-xs lpm-quick-due" data-days="3">{{ __('lightpm::messages.btn_plus_3d') }}</button>
            <button type="button" class="btn btn-default btn-xs lpm-quick-due" data-days="7">{{ __('lightpm::messages.btn_plus_7d') }}</button>
        </div>
    </div>
</div>

<script nonce="{{ \Helper::cspNonce() }}">
(function() {
    function addDaysIso(days) {
        var d = new Date();
        d.setDate(d.getDate() + days);
        var mm = String(d.getMonth() + 1).padStart(2, '0');
        var dd = String(d.getDate()).padStart(2, '0');
        return d.getFullYear() + '-' + mm + '-' + dd;
    }

    function bindQuickDue() {
        var dueInp = document.getElementById('lightpm_due_date');
        var btns = document.querySelectorAll('.lpm-quick-due');
        for (var i = 0; i < btns.length; i++) {
            btns[i].addEventListener('click', function() {
                if (!dueInp) return;
                var d = parseInt(this.getAttribute('data-days') || '0', 10);
                dueInp.value = addDaysIso(d);
            });
        }
    }

    function autoSwitchInternal() {
        // Exact InternalConversations switch button ID: #internal-conv-switch
        var btn = document.getElementById('internal-conv-switch');
        if (btn && !btn.classList.contains('active')) {
            btn.click();
        }
        // Default new task status to Active (1) instead of Pending (2)
        var statusSel = document.querySelector('select[name="status"]');
        if (statusSel && statusSel.value === '2') {
            statusSel.value = '1';
        }
    }

    function initAll() {
        bindQuickDue();
        autoSwitchInternal();
        // Retry once after jQuery / FreeScout init scripts finish
        setTimeout(autoSwitchInternal, 250);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
</script>
