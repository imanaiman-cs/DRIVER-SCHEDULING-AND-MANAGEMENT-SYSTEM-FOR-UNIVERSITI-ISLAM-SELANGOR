<?php
// ============================================================
// SDD_CLASS_303 - Driver (Data Access Layer, SDD_PKG_300)
// Reads and writes driver details (table `driver`) and licence classes (table `driver_licence`).
// A driver is a User with the Driver role: driver_id = user_id.
// ============================================================

class Driver
{
    public const LICENCE_CLASSES = ['D' => 'Class D (car, MPV, van)', 'GDL' => 'GDL (lorry)', 'PSV' => 'PSV (bus)'];
    public const CARPOOL = 'Carpool';
    public const MANAGEMENT = 'Management';
    public const CATEGORIES = [self::CARPOOL, self::MANAGEMENT];

    private const SELECT = "SELECT dr.*, u.name, u.staff_id, u.phone_no, u.email, u.status,
                                   (SELECT GROUP_CONCAT(l.licence_class ORDER BY FIELD(l.licence_class, 'D', 'GDL', 'PSV')) FROM driver_licence l WHERE l.driver_id = dr.driver_id) AS licence_classes,
                                   (SELECT GROUP_CONCAT(CONCAT(l.licence_class, ':', l.licence_expiry) ORDER BY FIELD(l.licence_class, 'D', 'GDL', 'PSV')) FROM driver_licence l WHERE l.driver_id = dr.driver_id) AS licence_expiries,
                                   (SELECT MIN(l.licence_expiry) FROM driver_licence l WHERE l.driver_id = dr.driver_id) AS licence_expiry
                              FROM driver dr JOIN `user` u ON u.user_id = dr.driver_id";

    /** Parses a driver row's per-class licence expiries into ['D' => 'YYYY-MM-DD', ...]. */
    public static function licenceMap(array $driver): array
    {
        $raw = $driver['licence_expiries'] ?? '';
        if (is_array($raw)) { return $raw; }
        $map = [];
        foreach (array_filter(explode(',', (string)$raw)) as $part) {
            [$cls, $exp] = array_pad(explode(':', $part, 2), 2, '');
            $cls = trim($cls); $exp = trim($exp);
            if ($cls !== '' && $exp !== '') { $map[$cls] = $exp; }
        }
        return $map;
    }

    /** Inserts the driver and licence rows ($licences = [class => expiryDate]). */
    public static function create(int $userID, array $licences, string $joinDate, string $category = self::CARPOOL): bool
    {
        Database::execute('INSERT INTO driver (driver_id, join_date, driver_category) VALUES (?, ?, ?)', [$userID, $joinDate, self::category($category)]);
        self::saveLicences($userID, $licences);
        return true;
    }

    /** Saves changes to the licence details, the join date and the driver category ($licences = [class => expiryDate]). */
    public static function update(int $driverID, array $licences, string $joinDate, string $category = self::CARPOOL): bool
    {
        Database::execute('UPDATE driver SET join_date = ?, driver_category = ? WHERE driver_id = ?', [$joinDate, self::category($category), $driverID]);
        self::saveLicences($driverID, $licences);
        return true;
    }

    private static function saveLicences(int $driverID, array $licences): void
    {
        Database::execute('DELETE FROM driver_licence WHERE driver_id = ?', [$driverID]);
        foreach ($licences as $c => $expiry) {
            if (isset(self::LICENCE_CLASSES[$c])) {
                Database::execute('INSERT INTO driver_licence (driver_id, licence_class, licence_expiry) VALUES (?, ?, ?)', [$driverID, $c, $expiry]);
            }
        }
    }

    public static function findByID(int $driverID): ?array
    {
        return Database::queryOne(self::SELECT . ' WHERE dr.driver_id = ?', [$driverID]);
    }

    /** Locks the driver row until the transaction ends, so two assignments of one driver run one after the other. */
    public static function lock(int $driverID): void
    {
        Database::query('SELECT driver_id FROM driver WHERE driver_id = ? FOR UPDATE', [$driverID]);
    }

    /** Active drivers. */
    public static function findActive(): array
    {
        return Database::query(self::SELECT . " WHERE u.status = 'Active' ORDER BY u.name");
    }

    /** Active driver licence rows expiring within $days days (or already expired). */
    public static function findExpiringLicences(int $days = 30): array
    {
        return Database::query("SELECT l.driver_id, u.name, l.licence_class, l.licence_expiry
                                  FROM driver_licence l
                                  JOIN `user` u ON u.user_id = l.driver_id
                                 WHERE u.status = 'Active' AND l.licence_expiry < DATE_ADD(CURDATE(), INTERVAL ? DAY)
                                 ORDER BY l.licence_expiry, u.name, FIELD(l.licence_class, 'D', 'GDL', 'PSV')", [$days]);
    }

    /** The drivers for which every SQL condition holds (used by the RuleEngine; the conditions are fixed text, values are bound). */
    public static function findWhere(array $conditions, array $params = []): array
    {
        return Database::query(self::SELECT . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : '') . ' ORDER BY u.name', $params);
    }

    /** Every driver (also inactive), for filters and reports. */
    public static function findAll(): array
    {
        return Database::query(self::SELECT . ' ORDER BY u.name');
    }

    /** Does the driver hold the licence class, and is that class's licence still valid on $onDate? */
    public static function hasLicence(array $driver, string $licenceClass, ?string $onDate = null): bool
    {
        $map = self::licenceMap($driver);
        return isset($map[$licenceClass]) && $map[$licenceClass] >= ($onDate ?? date('Y-m-d'));
    }

    /**
     * Is the driver free in [start, end)? No overlapping request or internal task that is not Cancelled or Rejected,
     * and no approved schedule change on those dates (SDD 5.25.2.1).
     */
    public static function isAvailable(int $driverID, string $start, string $end, array $exceptTaskIDs = [], int $exceptRequestID = 0): bool
    {
        return !Task::findOverlapping($driverID, $start, $end, $exceptTaskIDs, $exceptRequestID)
            && !ScheduleChange::isApprovedOn($driverID, substr($start, 0, 10), date('Y-m-d', strtotime($end) - 1));
    }

    /** Tasks this month: request tasks, internal tasks and welfare duty (SRS UC009 1.3). */
    public static function countTasks(int $driverID, string $month): int
    {
        return (int)(self::monthCounts($month)[$driverID]['tasks'] ?? 0);
    }

    /** Tasks this month that start on a Saturday or Sunday. */
    public static function countWeekendTasks(int $driverID, string $month): int
    {
        return (int)(self::monthCounts($month)[$driverID]['weekend'] ?? 0);
    }

    private static function category(string $c): string { return in_array($c, self::CATEGORIES, true) ? $c : self::CARPOOL; }

    /** True for a Management driver (serves top management only; chosen through Select Management Driver, never recommended). */
    public static function isManagement(array $driver): bool
    {
        return ($driver['driver_category'] ?? self::CARPOOL) === self::MANAGEMENT;
    }

    /** Years since the join date. */
    public static function getYearsOfExperience(array $driver, ?string $onDate = null): float
    {
        if (empty($driver['join_date'])) { return 0.0; }
        return max(0.0, round((strtotime($onDate ?? date('Y-m-d')) - strtotime($driver['join_date'])) / (365.25 * 86400), 1));
    }

    /** Is the driver on welfare duty during [start, end)? */
    public static function isOnWelfareDuty(int $driverID, string $start, string $end): bool
    {
        return (bool)Database::value("SELECT 1 FROM task WHERE driver_id = ? AND task_source = 'Welfare Duty' AND status IN ('Driver Assigned', 'Approved', 'Completed')
                                       AND start_datetime < ? AND end_datetime > ? LIMIT 1", [$driverID, $end, $start]);
    }

    /**
     * Did a welfare duty of the driver end on the day before the trip starts? Returns the hours between that end (12:00 am of the trip day)
     * and $start, or null. The driver of the task is the actual driver, so a replaced driver counts, not the one who was replaced.
     */
    public static function welfareEndedBefore(int $driverID, string $start): ?float
    {
        $day = date('Y-m-d', strtotime($start));
        $end = Database::value("SELECT MAX(end_datetime) FROM task WHERE driver_id = ? AND task_source = 'Welfare Duty' AND status IN ('Driver Assigned', 'Approved', 'Completed')
                                 AND end_datetime >= ? AND end_datetime <= ? AND end_datetime <= ?", [$driverID, $day . ' 00:00:00', $day . ' 23:59:59', $start]);
        return $end ? round((strtotime($start) - strtotime($end)) / 3600, 1) : null;
    }

    /**
     * Did the driver just come back? True when a task of the driver ended, or an approved leave ended, within $hours before $start.
     * Only a flag for the Administrative Assistant (UC009): the driver is not removed.
     */
    public static function recentlyReturned(int $driverID, string $start, int $hours): bool
    {
        $from = date('Y-m-d H:i:s', strtotime($start) - $hours * 3600);
        return (bool)Database::value("SELECT 1 FROM task WHERE driver_id = ? AND status IN ('Driver Assigned', 'Approved', 'Completed') AND end_datetime > ? AND end_datetime <= ? LIMIT 1", [$driverID, $from, $start])
            || (bool)Database::value("SELECT 1 FROM schedule_change WHERE driver_id = ? AND status = 'Approved' AND end_date >= DATE(?) AND end_date < DATE(?) LIMIT 1", [$driverID, $from, $start]);
    }

    /**
     * Counts of every driver for a month (Y-m): request, internal, welfare, weekend, tasks (total) and hours.
     * Tasks that are Driver Assigned, Approved or Completed are counted.
     */
    public static function monthCounts(string $month): array
    {
        static $cache = [];
        if (isset($cache[$month])) { return $cache[$month]; }
        $from = $month . '-01 00:00:00';
        $to = date('Y-m-d 00:00:00', strtotime($month . '-01 +1 month'));
        $out = [];
        foreach (Database::query("SELECT driver_id, task_source, COUNT(*) AS n, SUM(DAYOFWEEK(start_datetime) IN (1, 7)) AS wk,
                                         SUM(TIMESTAMPDIFF(MINUTE, start_datetime, end_datetime)) AS mins
                                    FROM task WHERE driver_id IS NOT NULL AND status IN ('Driver Assigned', 'Approved', 'Completed')
                                     AND start_datetime >= ? AND start_datetime < ? GROUP BY driver_id, task_source", [$from, $to]) as $r) {
            $d = (int)$r['driver_id'];
            $out[$d] ??= ['request' => 0, 'internal' => 0, 'welfare' => 0, 'weekend' => 0, 'tasks' => 0, 'hours' => 0.0];
            $key = ['Request' => 'request', 'Internal' => 'internal', 'Welfare Duty' => 'welfare'][$r['task_source']];
            $out[$d][$key] += (int)$r['n'];
            $out[$d]['weekend'] += (int)$r['wk'];
            $out[$d]['tasks'] += (int)$r['n'];
            $out[$d]['hours'] += round((int)$r['mins'] / 60, 1);
        }
        return $cache[$month] = $out;
    }
}
