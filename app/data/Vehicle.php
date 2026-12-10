<?php
// ============================================================
// SDD_CLASS_305 - Vehicle (Data Access Layer, SDD_PKG_300)
// Reads and writes vehicles. A vehicle is never deleted: it is deactivated.
// ============================================================

class Vehicle
{
    public const TYPES = ['Car', 'MPV', 'Van', 'Bus', 'Lorry'];
    public const FUEL_TYPES = ['Petrol', 'Diesel'];
    public const FUEL_LEVELS = ['Full', '3/4', '1/2', '1/4', 'Empty'];
    public const ACTIVE = 'Active';
    public const MAINTENANCE = 'Under Maintenance';
    public const INACTIVE = 'Inactive';

    /** Vehicles that match the filter (type, status). */
    public static function findAll(array $filter = []): array
    {
        $w = []; $p = [];
        if (!empty($filter['type'])) { $w[] = 'type = ?'; $p[] = $filter['type']; }
        if (!empty($filter['status'])) { $w[] = 'status = ?'; $p[] = $filter['status']; }
        return Database::query('SELECT * FROM vehicle' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . " ORDER BY FIELD(status, 'Active', 'Under Maintenance', 'Inactive'), FIELD(type, 'Car', 'MPV', 'Van', 'Bus', 'Lorry'), plate_no", $p);
    }

    public static function findByID(int $vehicleID, bool $forUpdate = false): ?array
    {
        return Database::queryOne('SELECT * FROM vehicle WHERE vehicle_id = ?' . ($forUpdate ? ' FOR UPDATE' : ''), [$vehicleID]);
    }

    public static function findByPlate(string $plateNo): ?array
    {
        return Database::queryOne('SELECT * FROM vehicle WHERE plate_no = ?', [$plateNo]);
    }

    /** Inserts the vehicle (Active) and returns its ID. */
    public static function create(array $d): int
    {
        $photo = isset($d['photo']) && $d['photo'] !== '' ? (string)$d['photo'] : null;
        Database::execute("INSERT INTO vehicle (plate_no, type, brand, model, fuel_type, capacity, licence_required, current_mileage, fuel_level, status, photo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', ?)",
            [$d['plate_no'], $d['type'], $d['brand'], $d['model'], $d['fuel_type'], (int)$d['capacity'], $d['licence_required'], (int)$d['current_mileage'], $d['fuel_level'], $photo]);
        return Database::lastInsertId();
    }

    /** Saves the current fuel level, current mileage, status and optional photo. */
    public static function update(int $vehicleID, array $fields): bool
    {
        $set = []; $p = [];
        foreach (['current_mileage', 'fuel_level', 'status', 'photo'] as $k) {
            if (array_key_exists($k, $fields)) { $set[] = "$k = ?"; $p[] = $fields[$k]; }
        }
        if (!$set) { return false; }
        $p[] = $vehicleID;
        Database::execute('UPDATE vehicle SET ' . implode(', ', $set) . ' WHERE vehicle_id = ?', $p);
        return true;
    }

    /** Sets the status to Inactive. */
    public static function deactivate(int $vehicleID): bool
    {
        return Database::execute("UPDATE vehicle SET status = 'Inactive' WHERE vehicle_id = ?", [$vehicleID]) > 0;
    }

    /** Counts active vehicles of a type. */
    public static function countActive(string $type): int
    {
        return (int)Database::value("SELECT COUNT(*) FROM vehicle WHERE type = ? AND status = 'Active'", [$type]);
    }

    /** Locks active vehicle rows of a type inside an open transaction so concurrent submissions serialize cleanly. */
    public static function lockActiveByType(string $type): void
    {
        Database::query("SELECT vehicle_id FROM vehicle WHERE type = ? AND status = 'Active' FOR UPDATE", [$type]);
    }

    /**
     * Active vehicles of a type minus overlapping active non-Pay-and-Claim request quantities (with 1-hour buffer)
     * and overlapping Internal / Welfare Duty tasks holding vehicles of that type. Never below 0.
     */
    public static function unitsLeft(string $type, string $start, string $end, int $exceptRequestID = 0, int $exceptTaskID = 0, int $beforeRequestID = 0): int
    {
        $total = self::countActive($type);
        $buf = (int)setting('BUFFER_HOURS');
        $reqSql = "SELECT COALESCE(SUM(r.quantity), 0) FROM request r
                   WHERE r.vehicle_type = ?
                     AND r.depart_datetime < ? AND ? < DATE_ADD(r.return_datetime, INTERVAL ? HOUR)
                     AND r.status IN ('Pending', 'Approved by HoD', 'Driver Assigned', 'Approved')
                     AND r.driver_option <> 'Pay and Claim'";
        $reqP = [$type, $end, $start, $buf];
        if ($beforeRequestID > 0) {
            $reqSql .= ' AND r.request_id < ?';
            $reqP[] = $beforeRequestID;
        } elseif ($exceptRequestID > 0) {
            $reqSql .= ' AND r.request_id <> ?';
            $reqP[] = $exceptRequestID;
        }
        $used = (int)Database::value($reqSql, $reqP);

        $taskSql = "SELECT COUNT(DISTINCT t.vehicle_id) FROM task t
                    JOIN vehicle v ON v.vehicle_id = t.vehicle_id
                    WHERE v.type = ? AND v.status = 'Active'
                      AND t.task_source IN ('Internal', 'Welfare Duty')
                      AND t.status NOT IN ('Rejected', 'Cancelled')
                      AND t.start_datetime < ? AND ? < t.end_datetime";
        $taskP = [$type, $end, $start];
        if ($exceptTaskID > 0) {
            $taskSql .= ' AND t.task_id <> ?';
            $taskP[] = $exceptTaskID;
        }
        $tasks = (int)Database::value($taskSql, $taskP);
        return max($total - $used - $tasks, 0);
    }

    /** Updates mileage, fuel level and status after a task report (a vehicle that cannot be used goes Under Maintenance). */
    public static function updateFromReport(int $vehicleID, int $mileage, string $fuelLevel, bool $canBeUsed): void
    {
        Database::execute('UPDATE vehicle SET current_mileage = ?, fuel_level = ? WHERE vehicle_id = ?', [$mileage, $fuelLevel, $vehicleID]);
        if (!$canBeUsed) { Database::execute("UPDATE vehicle SET status = 'Under Maintenance' WHERE vehicle_id = ? AND status = 'Active'", [$vehicleID]); }
    }

    /**
     * Active vehicles (of a type, or of any type) that are free in [start, end): not used by an active request task
     * (depart to return + 1-hour buffer), internal task or welfare duty in that period.
     */
    public static function findFree(?string $type, string $start, string $end, int $exceptRequestID = 0, int $exceptTaskID = 0): array
    {
        $buf = (int)setting('BUFFER_HOURS');
        $p = [];
        $sql = "SELECT v.* FROM vehicle v WHERE v.status = 'Active'";
        if ($type) { $sql .= ' AND v.type = ?'; $p[] = $type; }
        $sql .= " AND NOT EXISTS (
                      SELECT 1 FROM task t
                      LEFT JOIN request r ON r.request_id = t.request_id
                      WHERE t.vehicle_id = v.vehicle_id
                        AND t.status NOT IN ('Rejected', 'Cancelled')
                        AND (t.request_id IS NULL OR r.status NOT IN ('Rejected', 'Cancelled', 'Lapsed'))
                        AND t.task_id <> ?
                        AND (t.request_id IS NULL OR t.request_id <> ?)
                        AND COALESCE(r.depart_datetime, t.start_datetime) < ?
                        AND COALESCE(DATE_ADD(r.return_datetime, INTERVAL ? HOUR), t.end_datetime) > ?
                  )
                  ORDER BY FIELD(v.type, 'Car', 'MPV', 'Van', 'Bus', 'Lorry'), v.capacity, v.plate_no";
        array_push($p, $exceptTaskID, $exceptRequestID, $end, $buf, $start);
        return Database::query($sql, $p);
    }
}
