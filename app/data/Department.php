<?php
// ============================================================
// SDD_CLASS_304 - Department (Data Access Layer, SDD_PKG_300)
// Reads departments and the department each one reports to.
// ============================================================

class Department
{
    /** Ensures an already-imported database has the full UIS directory (45 entries, IDs 1..7 preserved). */
    public static function syncUisDirectory(): void
    {
        static $synced = false;
        if ($synced) { return; }
        $synced = true;
        try {
            if ((int)Database::value('SELECT COUNT(*) FROM department') >= 45) { return; }
            $exec = [
                [8,  'Office of the Deputy Vice-Chancellor (Academic & Internationalisation)', 1],
                [9,  'Office of the Deputy Vice-Chancellor (Student Affairs & Alumni)', 1],
                [10, 'Office of the Deputy Vice-Chancellor (Research, Community & Industry Network)', 1],
                [11, 'Office of the Chief Information Officer (CIO)', 1],
            ];
            foreach ($exec as [$id, $name, $parent]) {
                Database::execute("INSERT IGNORE INTO department (department_id, department_name, parent_department_id, status) VALUES (?, ?, ?, 'Active')", [$id, $name, $parent]);
            }
            Database::execute('UPDATE department SET parent_department_id = 8 WHERE department_id = 3 AND parent_department_id = 1');
            Database::execute('UPDATE department SET parent_department_id = 9 WHERE department_id = 4 AND parent_department_id = 1');
            Database::execute("UPDATE department SET department_name = 'Faculty of Creative Multimedia and Computing (FMKK)', parent_department_id = 8 WHERE department_id = 6 AND department_name = 'Faculty of Science and Technology'");
            $rows = [
                [12, 'Corporate Communications Division', 1],
                [13, 'Business Development Division', 1],
                [14, 'Strategic Planning and Quality Division', 1],
                [15, 'Internal Audit Division', 1],
                [16, 'Faculty of Islamic Civilisation Studies (FPPI)', 8],
                [17, 'Faculty of Shariah and Law (FSU)', 8],
                [18, 'Faculty of Economics, Accountancy and Management (FEPP)', 8],
                [19, 'Faculty of Social Sciences (FSS)', 8],
                [20, 'Centre for Postgraduate Studies (PPS)', 8],
                [21, 'Matriculation Centre', 8],
                [22, 'Centre for Learning', 8],
                [23, 'Centre for International Relations', 8],
                [24, 'Student Residential Management Division', 9],
                [25, 'Alumni Division', 9],
                [26, 'Sports Centre', 9],
                [27, 'Al-Azhar Mosque', 9],
                [28, 'Research Management and Innovation Centre (RMIC)', 10],
                [29, 'UIS Press', 10],
                [30, 'TVET Education Centre', 10],
                [31, 'International Research Centre of Islamic Economics and Finance (IAEIS)', 10],
                [32, 'Institute of Hadith and Aqidah Studies (INHAD)', 10],
                [33, 'ICESCO Educational Centre in Malaysia', 10],
                [34, 'Centre for Islamic Technology Innovation', 10],
                [35, 'Halal Centre of Excellence', 10],
                [36, 'Centre for Orang Asli Ethnic Studies', 10],
                [37, 'Human Resource Management Division', 2],
                [38, 'Academic Management Division (BPA)', 2],
                [39, 'Secretariat and Governance Division', 2],
                [40, 'Marketing Division', 2],
                [41, 'Security Division', 2],
                [42, 'Development and Facility Management Division', 2],
                [43, 'Legal Governance Division (BTUP)', 2],
                [44, 'Centralised Payment and Operations Division', 7],
                [45, "Information Resource Management Division (Imam Al-Syafi'i Library)", 11],
            ];
            foreach ($rows as [$id, $name, $parent]) {
                Database::execute("INSERT IGNORE INTO department (department_id, department_name, parent_department_id, status) VALUES (?, ?, ?, 'Active')", [$id, $name, $parent]);
            }
        } catch (Throwable $e) {
            appLog('error', 'Department::syncUisDirectory: ' . $e->getMessage());
        }
    }

    /** Active departments. */
    public static function findAll(): array
    {
        self::syncUisDirectory();
        return Database::query("SELECT d.*, p.department_name AS parent_name FROM department d LEFT JOIN department p ON p.department_id = d.parent_department_id
                                 WHERE d.status = 'Active' ORDER BY d.department_name");
    }

    public static function findByID(int $departmentID): ?array
    {
        return Database::queryOne('SELECT * FROM department WHERE department_id = ?', [$departmentID]);
    }

    /**
     * The head of the department: its active Head of Department, or the Head of Admin for BPI.
     * $exceptUserID leaves one user out (the head is never asked to approve their own request).
     */
    public static function getHead(?int $departmentID, int $exceptUserID = 0): ?array
    {
        if (!$departmentID) { return null; }
        return Database::queryOne("SELECT * FROM `user` WHERE department_id = ? AND role IN ('Head of Department', 'Head of Admin') AND status = 'Active' AND user_id <> ?
                                   ORDER BY FIELD(role, 'Head of Department', 'Head of Admin'), user_id LIMIT 1", [$departmentID, $exceptUserID]);
    }

    /**
     * Walks up the parent_department_id chain starting at $startParentID until an active head is found.
     * Allows intermediate executive offices (e.g. Deputy Vice-Chancellor offices) without a registered head yet
     * to escalate cleanly to the next ancestor (e.g. Office of the Vice-Chancellor).
     */
    public static function findAncestorHead(?int $startParentID, int $exceptUserID = 0): ?array
    {
        $seen = [];
        $cur = (int)$startParentID;
        while ($cur > 0 && !isset($seen[$cur])) {
            $seen[$cur] = true;
            if ($head = self::getHead($cur, $exceptUserID)) { return $head; }
            $row = self::findByID($cur);
            $cur = (int)($row['parent_department_id'] ?? 0);
        }
        return null;
    }

    /** The parent department, or null for top management. */
    public static function getParent(int $departmentID): ?array
    {
        return Database::queryOne('SELECT p.* FROM department d JOIN department p ON p.department_id = d.parent_department_id WHERE d.department_id = ?', [$departmentID]);
    }

    /** IDs of the departments that report to this one. */
    public static function findChildren(int $departmentID): array
    {
        return array_map('intval', array_column(Database::query('SELECT department_id FROM department WHERE parent_department_id = ?', [$departmentID]), 'department_id'));
    }

    /** IDs of departments that already have an active Head of Department (or Head of Admin for BPI). */
    public static function findIdsWithHead(): array
    {
        return array_map('intval', array_column(
            Database::query("SELECT DISTINCT department_id FROM `user` WHERE role IN ('Head of Department', 'Head of Admin') AND status = 'Active'"),
            'department_id'
        ));
    }

    /**
     * IDs of child and descendant departments whose Head of Department requests route to $departmentID
     * (direct children plus descendants of any intermediate office that does not yet have an active head).
     */
    public static function findManagedSubDepartments(int $departmentID): array
    {
        $all = Database::query("SELECT department_id, parent_department_id FROM department WHERE status = 'Active'");
        $byParent = [];
        foreach ($all as $r) {
            $p = (int)($r['parent_department_id'] ?? 0);
            if ($p > 0) { $byParent[$p][] = (int)$r['department_id']; }
        }
        $hasHead = array_flip(self::findIdsWithHead());
        $managed = [];
        $queue = $byParent[$departmentID] ?? [];
        $seen = [$departmentID => true];
        while ($queue) {
            $cid = array_shift($queue);
            if (isset($seen[$cid])) { continue; }
            $seen[$cid] = true;
            $managed[] = $cid;
            if (!isset($hasHead[$cid]) && !empty($byParent[$cid])) {
                foreach ($byParent[$cid] as $grand) { $queue[] = $grand; }
            }
        }
        return $managed;
    }
}
