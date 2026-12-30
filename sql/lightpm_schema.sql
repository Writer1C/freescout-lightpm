-- ============================================================================
-- LightPM for FreeScout — Standalone Database Schema & BI Analytics Views
-- Compatible with MariaDB 10.4+/11.x and MySQL 5.7+/8.0+
-- Usage:
--   mysql -u root -p freescout < sql/lightpm_schema.sql
-- ============================================================================

CREATE TABLE IF NOT EXISTS lightpm_projects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(32) NULL,
    name VARCHAR(160) NOT NULL,
    description TEXT NULL,
    color VARCHAR(16) NOT NULL DEFAULT '#2563eb',
    owner_user_id INT UNSIGNED NULL,
    target_date DATE NULL,
    status ENUM('active','on_hold','completed','archived') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_lightpm_proj_status (status),
    INDEX idx_lightpm_proj_owner (owner_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lightpm_tasks (
    conversation_id INT UNSIGNED PRIMARY KEY,
    project_id INT UNSIGNED NULL,
    creator_user_id INT UNSIGNED NOT NULL,
    due_date DATE NULL,
    original_due_date DATE NULL,
    reschedule_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    workflow_status ENUM('in_progress','submitted','rework','accepted') NOT NULL DEFAULT 'in_progress',
    submitted_at DATETIME NULL,
    submitted_by_user_id INT UNSIGNED NULL,
    completion_report TEXT NULL,
    accepted_at DATETIME NULL,
    accepted_by_user_id INT UNSIGNED NULL,
    completed_on_time TINYINT(1) NULL COMMENT '1 = accepted on/before due_date, 0 = late',
    escalated_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_lightpm_task_project (project_id),
    INDEX idx_lightpm_task_creator (creator_user_id),
    INDEX idx_lightpm_task_due_status (workflow_status, due_date),
    CONSTRAINT fk_lightpm_tasks_project
        FOREIGN KEY (project_id) REFERENCES lightpm_projects(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lightpm_subtasks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    assignee_user_id INT UNSIGNED NULL,
    due_date DATE NULL,
    is_done TINYINT(1) NOT NULL DEFAULT 0,
    done_at DATETIME NULL,
    done_by_user_id INT UNSIGNED NULL,
    report_text TEXT NULL,
    linked_conversation_id INT UNSIGNED NULL COMMENT 'Child conversation id when promoted to a linked sub-ticket',
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_lightpm_sub_conv (conversation_id),
    INDEX idx_lightpm_sub_assignee (assignee_user_id, is_done),
    INDEX idx_lightpm_sub_linked (linked_conversation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lightpm_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT UNSIGNED NOT NULL,
    actor_user_id INT UNSIGNED NOT NULL,
    event_type ENUM(
        'created',
        'deadline_set',
        'deadline_changed',
        'subtask_added',
        'subtask_done',
        'subtask_reopened',
        'subtask_promoted',
        'submitted',
        'rework',
        'accepted',
        'project_changed',
        'escalated'
    ) NOT NULL,
    old_value VARCHAR(255) NULL,
    new_value VARCHAR(255) NULL,
    comment TEXT NULL,
    notified_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_lightpm_ev_conv (conversation_id, created_at),
    INDEX idx_lightpm_ev_type (event_type, created_at),
    INDEX idx_lightpm_ev_notif (notified_at, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Optional BI / Analytics SQL Views (DataGrip, Metabase, Grafana, n8n)
-- ============================================================================

CREATE OR REPLACE VIEW v_lightpm_tasks_overview AS
SELECT
    t.conversation_id,
    c.number AS ticket_number,
    c.subject,
    c.mailbox_id,
    c.status AS freescout_status,
    t.workflow_status,
    t.project_id,
    p.code AS project_code,
    p.name AS project_name,
    t.creator_user_id,
    TRIM(CONCAT_WS(' ', uc.first_name, uc.last_name)) AS creator_name,
    c.user_id AS assignee_user_id,
    TRIM(CONCAT_WS(' ', ua.first_name, ua.last_name)) AS assignee_name,
    ua.email AS assignee_email,
    t.due_date,
    t.original_due_date,
    t.reschedule_count,
    CASE
        WHEN t.workflow_status != 'accepted' AND t.due_date IS NOT NULL AND t.due_date < CURDATE()
            THEN DATEDIFF(CURDATE(), t.due_date)
        ELSE 0
    END AS overdue_days,
    t.submitted_at,
    t.accepted_at,
    t.completed_on_time,
    (SELECT COUNT(*) FROM lightpm_subtasks s WHERE s.conversation_id = t.conversation_id) AS subtasks_total,
    (SELECT COUNT(*) FROM lightpm_subtasks s WHERE s.conversation_id = t.conversation_id AND s.is_done = 1) AS subtasks_done,
    t.created_at,
    t.updated_at
FROM lightpm_tasks t
JOIN conversations c ON c.id = t.conversation_id AND c.state = 2
LEFT JOIN lightpm_projects p ON p.id = t.project_id
LEFT JOIN users uc ON uc.id = t.creator_user_id
LEFT JOIN users ua ON ua.id = c.user_id;

CREATE OR REPLACE VIEW v_lightpm_discipline_by_user AS
SELECT
    u.id AS user_id,
    TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS user_name,
    u.email,
    COUNT(t.conversation_id) AS total_tasks,
    SUM(CASE WHEN t.workflow_status = 'accepted' THEN 1 ELSE 0 END) AS accepted_total,
    SUM(CASE WHEN t.workflow_status = 'accepted' AND t.completed_on_time = 1 THEN 1 ELSE 0 END) AS accepted_on_time,
    SUM(CASE WHEN t.workflow_status = 'accepted' AND t.completed_on_time = 0 THEN 1 ELSE 0 END) AS accepted_late,
    SUM(CASE WHEN t.workflow_status IN ('in_progress', 'rework') THEN 1 ELSE 0 END) AS active_now,
    SUM(CASE WHEN t.workflow_status = 'submitted' THEN 1 ELSE 0 END) AS pending_review_now,
    SUM(CASE WHEN t.workflow_status != 'accepted' AND t.due_date IS NOT NULL AND t.due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_now,
    ROUND(
        100.0 * SUM(CASE WHEN t.workflow_status = 'accepted' AND t.completed_on_time = 1 THEN 1 ELSE 0 END)
        / NULLIF(SUM(CASE WHEN t.workflow_status = 'accepted' AND t.completed_on_time IS NOT NULL THEN 1 ELSE 0 END), 0),
        1
    ) AS on_time_pct,
    ROUND(AVG(t.reschedule_count), 2) AS avg_reschedules
FROM users u
JOIN conversations c ON c.user_id = u.id AND c.state = 2
JOIN lightpm_tasks t ON t.conversation_id = c.id
GROUP BY u.id, u.first_name, u.last_name, u.email;

CREATE OR REPLACE VIEW v_lightpm_projects_summary AS
SELECT
    p.id AS project_id,
    p.code,
    p.name,
    p.color,
    p.status,
    p.target_date,
    TRIM(CONCAT_WS(' ', uo.first_name, uo.last_name)) AS owner_name,
    COUNT(t.conversation_id) AS tasks_total,
    SUM(CASE WHEN t.workflow_status = 'accepted' THEN 1 ELSE 0 END) AS tasks_accepted,
    SUM(CASE WHEN t.workflow_status = 'submitted' THEN 1 ELSE 0 END) AS tasks_submitted,
    SUM(CASE WHEN t.workflow_status IN ('in_progress', 'rework') THEN 1 ELSE 0 END) AS tasks_active,
    SUM(CASE WHEN t.workflow_status != 'accepted' AND t.due_date IS NOT NULL AND t.due_date < CURDATE() THEN 1 ELSE 0 END) AS tasks_overdue,
    ROUND(
        100.0 * SUM(CASE WHEN t.workflow_status = 'accepted' THEN 1 ELSE 0 END)
        / NULLIF(COUNT(t.conversation_id), 0),
        1
    ) AS progress_pct,
    MIN(CASE WHEN t.workflow_status != 'accepted' THEN t.due_date END) AS nearest_due_date
FROM lightpm_projects p
LEFT JOIN users uo ON uo.id = p.owner_user_id
LEFT JOIN lightpm_tasks t ON t.project_id = p.id
LEFT JOIN conversations c ON c.id = t.conversation_id AND c.state = 2
GROUP BY p.id, p.code, p.name, p.color, p.status, p.target_date, uo.first_name, uo.last_name;
