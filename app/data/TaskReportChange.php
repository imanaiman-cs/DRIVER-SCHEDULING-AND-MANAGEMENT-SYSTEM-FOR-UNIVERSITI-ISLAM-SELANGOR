<?php
// ============================================================
// TaskReportChange (Data Access Layer)
// The edit history of task reports: each time a driver corrects a report, the fields that changed
// (old -> new value), who changed them and when. Rows are only added, never changed or deleted.
// ============================================================

class TaskReportChange
{
    /**
     * True when the table exists. A database imported before it was added gets it here (CREATE TABLE IF NOT EXISTS,
     * same as database/migrations/2026-12-01-task-report-change.sql). Call it outside a transaction.
     */
    public static function ready(): bool
    {
        static $ok = null;
        if ($ok !== null) { return $ok; }
        try {
            Database::execute("CREATE TABLE IF NOT EXISTS task_report_change (
                change_id  INT NOT NULL AUTO_INCREMENT,
                report_id  INT NOT NULL,
                changed_by INT DEFAULT NULL,
                changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                changes    TEXT NOT NULL COMMENT 'JSON: {field: [old, new]}',
                PRIMARY KEY (change_id),
                KEY idx_report_change_report (report_id, changed_at),
                CONSTRAINT fk_report_change_report FOREIGN KEY (report_id) REFERENCES task_report (report_id),
                CONSTRAINT fk_report_change_user FOREIGN KEY (changed_by) REFERENCES `user` (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            return $ok = true;
        } catch (Throwable $e) {
            appLog('error', 'TaskReportChange::ready: ' . $e->getMessage());
            return $ok = false;
        }
    }

    /** Saves one edit: $changes = [field => [old, new]]. */
    public static function record(int $reportID, ?int $userID, array $changes): void
    {
        if (!$changes || !self::ready()) { return; }
        Database::execute('INSERT INTO task_report_change (report_id, changed_by, changes) VALUES (?, ?, ?)',
            [$reportID, $userID, json_encode($changes, JSON_UNESCAPED_UNICODE)]);
    }

    /** The edits of a report, oldest first, with the name of the user; 'changes' decoded. */
    public static function findByReport(int $reportID): array
    {
        if (!self::ready()) { return []; }
        $rows = Database::query('SELECT c.*, u.name AS changed_by_name FROM task_report_change c LEFT JOIN `user` u ON u.user_id = c.changed_by
                                 WHERE c.report_id = ? ORDER BY c.changed_at, c.change_id', [$reportID]);
        foreach ($rows as &$r) { $r['changes'] = json_decode((string)$r['changes'], true) ?: []; }
        return $rows;
    }
}
