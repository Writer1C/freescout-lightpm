# Changelog

All notable changes to **LightPM for FreeScout** will be documented in this file.

## [1.0.0] - 2026-12-30

### Added
- **Dedicated Virtual Task Mailboxes (no IMAP required):** mark any mailbox as virtual in `/lightpm` Settings so FreeScout UI and workflows treat it as active while `freescout:fetch-emails` safely skips it.
- **Task Right Sidebar (`📋 LightPM`):**
  - Clear role display (**Creator** & **Lead Assignee**), live overdue/countdown badges, and prominent top **"Awaiting your review"** action banner for Creators & Admins.
  - Deadlines with quick date buttons (`Today`, `+3d`, `+7d`), optional mandatory due date enforcement, and **audited rescheduling** (mandatory reason + reschedule counter + timeline note).
  - **Group Checklists (Subtasks):** per-item assignee, due date, progress bar, mandatory completion report, and **1-click promote to linked internal sub-ticket** (accepting the child sub-ticket auto-completes the parent checklist item).
  - **Strict Acceptance Workflow:** mandatory completion report on submission (`Submit for Review`), **Creator/Admin-only** `Accept & Close` and `Return for Rework` (with mandatory remarks), plus automatic `on-time / late` discipline tracking.
- **Projects & Tasks Dashboard (`/lightpm`):**
  - Live KPI cards (Open, Overdue, Pending Review, Accepted in 7d), quick filters (`All Open`, `Overdue`, `Pending Review`, `Accepted`, `My Tasks`, `Created by Me`), and project/assignee filters.
  - **Lightweight Project Portfolios:** create, inline-edit, color-code, track completion progress & overdue counts, and launch `+ Task` pre-linked to a project.
  - **Non-admin Privacy Enforcement:** regular users only see tasks in mailboxes they have access to and internal conversations they participate in (or public ones).
- **Seamless Community Module Integration:**
  - Works out of the box with **InternalConversations** (auto-switches new tasks to internal mode, auto-grants `internal_conversations.users` access when assigning lead/co-assignees/subtasks, compact scrollable access list).
  - Works out of the box with **MultiAssign** (co-assignees included in `My Tasks`, navbar badge, `conversation.is_user_assignee` policy filter fixing `403 Forbidden` for `PERM_VIEW_ONLY_ASSIGNED` users).
  - Respects native per-mailbox `usersAssignable()` and hidden-admin flags (`mailbox_user.hide`).
- **7 Complete Languages (161 keys × 7 = 1,127 strings, 100% parity):** English (`en`), Ukrainian (`uk`), Russian (`ru`), German (`de`), Spanish (`es`), French (`fr`), Italian (`it`).
- **FreeScout 1.8.255+ Compliance:** strict CSP (`nonce`), full Light & Dark Mode (`html.dm`), PHP 8.5 tested, Laravel migration + standalone SQL + 3 optional BI analytics views (`v_lightpm_*`).
