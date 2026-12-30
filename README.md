# LightPM — Lightweight Tasks & Project Portfolios for FreeScout

[![License: AGPL v3](https://img.shields.io/badge/License-AGPL_v3-blue.svg)](https://www.gnu.org/licenses/agpl-3.0)
[![FreeScout](https://img.shields.io/badge/FreeScout-1.8.255%2B-0ea5e9.svg)](https://freescout.net/)
[![PHP](https://img.shields.io/badge/PHP-7.4%20%E2%80%94%208.5-777bb4.svg)](https://www.php.net/)
[![Languages](https://img.shields.io/badge/i18n-7%20languages-16a34a.svg)](#multilingual-support-7-languages)

**LightPM** brings structured internal task management, audited deadlines, group checklists, creator-only acceptance, and lightweight project portfolios directly into [FreeScout](https://freescout.net/) — without heavy Gantt charts or external PM tools.

> **Language guides:** [English README](README.md) · [Инструкция пользователя (RU)](docs/USER_GUIDE_RU.md)

---

## Why LightPM?

Teams using FreeScout often want to manage internal department tasks in the same familiar interface — without cluttering customer support queues or losing accountability in chat threads.

**LightPM** solves this with zero FreeScout core modifications:
- **No external emails leaked:** works seamlessly with `InternalConversations` and virtual no-IMAP task mailboxes.
- **No silent self-closing:** only the **Creator (Issuer)** or an **Admin** can accept and close a task — after the assignee submits a mandatory completion report.
- **No silent deadline slipping:** changing an existing due date requires a mandatory reason, logged to the conversation timeline and audit table (`lightpm_events`).
- **Clear team accountability:** combine one **Lead Assignee** with optional **Co-Assignees** (`MultiAssign`) and a **Group Checklist** (with 1-click promotion of any item into a linked sub-ticket).

---

## Task Lifecycle

```mermaid
flowchart LR
    A["1. Created<br/>(In Progress)"] --> B["2. Execution<br/>Discussion + Checklist"]
    B --> C["3. Submit for Review<br/>(Mandatory Report)"]
    C --> D{"4. Creator / Admin<br/>Review"}
    D -- "Accept & Close" --> E["5. Accepted ✅<br/>Ticket Closed + On-Time/Late"]
    D -- "Return for Rework<br/>(Mandatory Remarks)" --> F["Rework ↩️<br/>Ticket Active Again"]
    F --> B
```

---

## Key Features

- **Dedicated Virtual Task Mailboxes (No IMAP Required):**
  Mark any mailbox as *Virtual (no IMAP)* in `/lightpm` → **Settings** so FreeScout UI and Workflows treat it as active while `freescout:fetch-emails` cleanly skips it.
- **Task Sidebar Panel (`📋 LightPM`):**
  - Clear role headers (**Creator** & **Lead Assignee**), live overdue/countdown badges, and a prominent top **"Awaiting your review"** action banner when a task is submitted.
  - Deadlines with quick date buttons (`Today`, `+3d`, `+7d`), optional mandatory due-date enforcement, and audited rescheduling.
  - **Group Checklists:** assign individual checklist items to teammates with optional dates, mandatory completion reports, progress bar, and **1-click promote to linked sub-ticket** (accepting the child sub-ticket automatically completes the parent checklist item).
  - **Creator/Admin-Only Acceptance:** `Accept & Close` records `completed_on_time` (`1`/`0`), removes review/overdue tags, and closes the conversation; `Return for Rework` requires remarks and reopens the conversation.
- **Projects & Tasks Dashboard (`/lightpm`):**
  - Top navbar entry with live attention badge (pending reviews for creators + overdue tasks).
  - Live KPI cards (*Open*, *Overdue*, *Pending Review*, *Accepted in 7d*), quick filters (*All Open*, *Overdue*, *Pending Review*, *Accepted*, *My Tasks*, *Created by Me*), project & assignee filters.
  - **Lightweight Project Portfolios:** create, inline-edit, color-code, track progress bars & overdue counts, and create new tasks pre-linked to a project.
  - **Privacy-Aware for Non-Admins:** regular agents only see tasks in mailboxes they have access to and internal conversations they participate in (or public ones).
- **Tight Community Module Integration (Optional but Seamless):**
  - **InternalConversations:** auto-switches new tasks in LightPM mailboxes to internal mode, automatically grants `internal_conversations.users` access when assigning lead/co-assignees/subtasks, and makes the access list compact & scrollable.
  - **MultiAssign:** co-assignees automatically appear in *My Tasks*, navbar badge counters, and pass FreeScout's `conversation.is_user_assignee` check (preventing `403 Forbidden` for agents with *"View only assigned conversations"*).
  - **Native FreeScout Permissions:** respects per-mailbox `$mailbox->usersAssignable()` and hidden-admin flags (`mailbox_user.hide`).
- **Modern FreeScout 1.8.255+ Ready:**
  - Strict Content Security Policy (`nonce="{{ \Helper::cspNonce() }}"`, zero inline event handlers).
  - Full Light & Dark Mode (`html.dm`) styling.
  - Tested on **PHP 8.5** and **MariaDB 11.8** (compatible with MySQL 5.7+/8.0+ and MariaDB 10.4+).

---

## Multilingual Support (7 Languages)

LightPM automatically follows each user's FreeScout profile locale (`161` strings × `7` languages, 100% key parity):

| Code | Language | Status |
| :--- | :--- | :---: |
| `en` | English | ✅ Complete |
| `uk` | Українська (Ukrainian) | ✅ Complete |
| `ru` | Русский (Russian) | ✅ Complete |
| `de` | Deutsch (German) | ✅ Complete |
| `es` | Español (Spanish) | ✅ Complete |
| `fr` | Français (French) | ✅ Complete |
| `it` | Italiano (Italian) | ✅ Complete |

---

## Installation

### 1. Clone into FreeScout `Modules/LightPM`

```bash
cd /path/to/freescout/Modules
git clone https://github.com/Writer1C/freescout-lightpm.git LightPM
```

*(In Docker setups where modules live in `/data/Modules`, clone or copy into `/data/Modules/LightPM` and set ownership to your web user, e.g. `chown -R nginx:www-data /data/Modules/LightPM`.)*

### 2. Clear cache, enable the module, and run migrations

Run as your web server user (e.g. `www-data` or `nginx`):

```bash
php artisan freescout:clear-cache
php artisan module:enable LightPM
php artisan module:migrate LightPM
php artisan freescout:clear-cache
```

*(Alternatively, you can apply [`sql/lightpm_schema.sql`](sql/lightpm_schema.sql) directly to your FreeScout database — it creates the same 4 tables plus 3 optional BI analytics views.)*

### 3. Configure Mailboxes

1. Open **`/lightpm`** from the top navigation bar and go to the **⚙️ Settings** tab (Admin only).
2. Enable **LightPM** for your task mailbox(es) *(for `InternalConversations` tickets, LightPM works automatically in every mailbox)*.
3. *(Optional)* If you created a dedicated internal task mailbox without IMAP/SMTP credentials, check **Virtual (no IMAP)** so `freescout:fetch-emails` skips it cleanly.
4. *(Optional)* Enable **Require due date** if every task must have a deadline.

---

## Optional BI / Analytics Views

Applying [`sql/lightpm_schema.sql`](sql/lightpm_schema.sql) adds three ready-to-use SQL views for DataGrip, Metabase, Grafana, or n8n automation:

- `v_lightpm_tasks_overview` — full task registry with project, creator, lead assignee, live `overdue_days`, and checklist completion counts.
- `v_lightpm_discipline_by_user` — per-employee on-time completion rate (`on_time_pct`), average reschedules, active/overdue/pending counts.
- `v_lightpm_projects_summary` — per-project progress percentage, task breakdown, overdue count, and nearest upcoming deadline.

---

## License

Released under the **GNU Affero General Public License v3.0 (AGPL-3.0)** — fully compatible with FreeScout core. See [LICENSE](LICENSE) for details.
