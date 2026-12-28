<?php
// ============================================================
// SDD_CLASS_306 - Request (Data Access Layer, SDD_PKG_300)
// Reads and writes vehicle requests.
// ============================================================

class Request
{
    public const PENDING = 'Pending';
    public const APPROVED_BY_HOD = 'Approved by HoD';
    public const DRIVER_ASSIGNED = 'Driver Assigned';
    public const APPROVED = 'Approved';
    public const REJECTED = 'Rejected';
    public const CANCELLED = 'Cancelled';
    public const LAPSED = 'Lapsed';
    public const COMPLETED = 'Completed';
    public const STATUSES = [self::PENDING, self::APPROVED_BY_HOD, self::DRIVER_ASSIGNED, self::APPROVED, self::REJECTED, self::CANCELLED, self::LAPSED, self::COMPLETED];
    /** A request in one of these still holds its reservation and can be cancelled. */
    public const ACTIVE_STATUSES = [self::PENDING, self::APPROVED_BY_HOD, self::DRIVER_ASSIGNED, self::APPROVED];

    public const WITH_DRIVER = 'With Driver';
    public const PAY_AND_CLAIM = 'Pay and Claim';
    public const SELF_DRIVE = 'Self Drive';
    public const OFFICIAL = 'Official';
    public const UNOFFICIAL = 'Unofficial';
    public const PERSONAL = 'Personal';
    /** The supporting document types (not needed for a Personal request). */
    public const DOCUMENT_TYPES = ['Minuted Invitation Letter', 'Minuted Instruction', 'Meeting Minutes', 'Working Paper with Budget'];

    /** The SELECT of requests with the requester, department, pickup location and approver names. */
    public const SELECT = "SELECT r.*, u.name AS requester_name, u.staff_id AS requester_staff_id, u.phone_no AS requester_phone, u.email AS requester_email,
                                  u.role AS requester_role, d.department_name, d.parent_department_id,
                                  COALESCE(NULLIF(pl.name, ''), r.pickup_location_other) AS pickup_location_name,
                                  COALESCE(NULLIF(r.officer_name, ''), u.name) AS officer_name,
                                  COALESCE(NULLIF(r.officer_phone, ''), u.phone_no) AS officer_phone,
                                  hu.name AS hod_name, au.name AS hoa_name, cu.name AS cancelled_by_name
                             FROM request r JOIN `user` u ON u.user_id = r.requester_id JOIN department d ON d.department_id = r.department_id
                             LEFT JOIN pickup_location pl ON pl.pickup_location_id = r.pickup_location_id
                             LEFT JOIN `user` hu ON hu.user_id = r.hod_id LEFT JOIN `user` au ON au.user_id = r.hoa_id LEFT JOIN `user` cu ON cu.user_id = r.cancelled_by";

    /** Inserts the request (Pending) and returns its ID. */
    public static function create(array $d): int
    {
        // dest_lat / dest_lng (the pin of the destination) only when the caller passes them (see coordsEnabled)
        $geo = array_key_exists('dest_lat', $d);
        Database::execute("INSERT INTO request (requester_id, department_id, vehicle_type, quantity, driver_option, purpose_type, purpose, destination, address,
                             pickup_location_id, pickup_location_other, officer_name, officer_phone, depart_datetime, return_datetime, no_of_passengers, document_type, document_path, distance_km, charge, is_urgent, is_outstation, status"
                             . ($geo ? ', dest_lat, dest_lng' : '') . ")
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending'" . ($geo ? ', ?, ?' : '') . ")",
            array_merge([$d['requester_id'], $d['department_id'], $d['vehicle_type'], $d['quantity'], $d['driver_option'], $d['purpose_type'], $d['purpose'], $d['destination'],
             $d['address'], $d['pickup_location_id'] ?? null, $d['pickup_location_other'] ?? null, $d['officer_name'] ?? null, $d['officer_phone'] ?? null,
             $d['depart_datetime'], $d['return_datetime'], $d['no_of_passengers'], $d['document_type'] ?? null, $d['document_path'] ?? null,
             $d['distance_km'] ?? null, $d['charge'] ?? null, (int)$d['is_urgent'], substr($d['return_datetime'], 0, 10) > substr($d['depart_datetime'], 0, 10) ? 1 : 0], $geo ? [$d['dest_lat'], $d['dest_lng']] : []));
        return Database::lastInsertId();
    }

    /**
     * True when request.dest_lat / dest_lng exist. A database imported before they were added gets them here
     * (ALTER TABLE, once; same as database/migrations/2026-12-01-request-dest-coords.sql). Call it outside a
     * transaction: ALTER TABLE commits.
     */
    public static function coordsEnabled(): bool
    {
        static $ok = null;
        if ($ok !== null) { return $ok; }
        try {
            if (Database::queryOne("SHOW COLUMNS FROM request LIKE 'dest_lat'")) { return $ok = true; }
            Database::execute('ALTER TABLE request ADD COLUMN dest_lat DECIMAL(9,6) DEFAULT NULL AFTER address, ADD COLUMN dest_lng DECIMAL(9,6) DEFAULT NULL AFTER dest_lat');
            return $ok = true;
        } catch (Throwable $e) {
            appLog('error', 'Request::coordsEnabled: ' . $e->getMessage());
            return $ok = false;
        }
    }

    /** The pin of the destination: ['lat' => float, 'lng' => float], or null when none was saved. */
    public static function findCoords(int $requestID): ?array
    {
        if (!self::coordsEnabled()) { return null; }
        $r = Database::queryOne('SELECT dest_lat, dest_lng FROM request WHERE request_id = ?', [$requestID]);
        return ($r && $r['dest_lat'] !== null && $r['dest_lng'] !== null) ? ['lat' => (float)$r['dest_lat'], 'lng' => (float)$r['dest_lng']] : null;
    }

    public static function findByID(int $requestID, bool $forUpdate = false): ?array
    {
        return Database::queryOne(self::SELECT . ' WHERE r.request_id = ?' . ($forUpdate ? ' FOR UPDATE' : ''), [$requestID]);
    }

    /** My Request. */
    public static function findByRequester(int $userID, array $filter = []): array
    {
        return self::search('r.requester_id = ?', [$userID], $filter);
    }

    /**
     * Department Request: requests from the department (not the head's own), and requests of the heads of the departments
     * that report to it (they are approved here).
     */
    public static function findByDepartment(int $departmentID, int $headUserID, array $filter = []): array
    {
        [$sql, $p] = self::departmentScope($departmentID, $headUserID);
        return self::search($sql, $p, $filter);
    }

    public static function departmentScope(int $departmentID, int $headUserID): array
    {
        $sub = Department::findManagedSubDepartments($departmentID);
        if (!$sub) {
            return ['(r.department_id = ? AND r.requester_id <> ?)', [$departmentID, $headUserID]];
        }
        return ['((r.department_id = ? AND r.requester_id <> ?)
                  OR (r.department_id IN (' . Database::placeholders($sub) . ") AND u.role IN ('Head of Department', 'Head of Admin')))",
                array_merge([$departmentID, $headUserID], $sub)];
    }

    /** All Request. */
    public static function findAll(array $filter = []): array
    {
        return self::search('1 = 1', [], $filter);
    }

    /**
     * Search with the filter: status, from, to (departure date), q (ID, destination or requester), order, limit, offset.
     * Returns ['rows' => [...], 'total' => n].
     */
    public static function search(string $scope, array $params, array $filter = []): array
    {
        $w = [$scope]; $p = $params;
        if (!empty($filter['status'])) { $w[] = 'r.status = ?'; $p[] = $filter['status']; }
        if (!empty($filter['from'])) { $w[] = 'r.depart_datetime >= ?'; $p[] = $filter['from'] . ' 00:00:00'; }
        if (!empty($filter['to'])) { $w[] = 'r.depart_datetime <= ?'; $p[] = $filter['to'] . ' 23:59:59'; }
        if (!empty($filter['q'])) { $w[] = '(r.request_id = ? OR r.destination LIKE ? OR u.name LIKE ?)'; $p[] = (int)ltrim($filter['q'], '#'); $p[] = '%' . $filter['q'] . '%'; $p[] = '%' . $filter['q'] . '%'; }
        if (!empty($filter['where'])) { $w[] = $filter['where']; }
        $where = ' WHERE ' . implode(' AND ', $w);
        $total = (int)Database::value('SELECT COUNT(*) FROM request r JOIN `user` u ON u.user_id = r.requester_id' . $where, $p);
        $order = $filter['order'] ?? 'r.date_submitted DESC, r.request_id DESC';
        $limit = isset($filter['limit']) ? ' LIMIT ' . (int)$filter['limit'] . ' OFFSET ' . (int)($filter['offset'] ?? 0) : '';
        return ['rows' => Database::query(self::SELECT . $where . " ORDER BY $order$limit", $p), 'total' => $total];
    }

    /**
     * How many requests depart in each month, by status, from $fromMonth ('YYYY-MM') to the end of $toMonth.
     * Returns ['2026-12' => ['Pending' => 2, 'Approved' => 1, ...], ...] (only months that have requests).
     */
    public static function countByMonth(string $scope, array $params, string $fromMonth, string $toMonth): array
    {
        $out = [];
        foreach (Database::query("SELECT DATE_FORMAT(r.depart_datetime, '%Y-%m') AS m, r.status, COUNT(*) AS n
                                    FROM request r JOIN `user` u ON u.user_id = r.requester_id
                                   WHERE $scope AND r.depart_datetime >= ? AND r.depart_datetime < ?
                                   GROUP BY m, r.status",
                                  array_merge($params, [$fromMonth . '-01 00:00:00', date('Y-m-d 00:00:00', strtotime($toMonth . '-01 +1 month'))])) as $r) {
            $out[$r['m']][$r['status']] = (int)$r['n'];
        }
        return $out;
    }

    /** Changes the status and writes RequestStatusHistory. $extra: other columns to set at the same time. */
    public static function updateStatus(int $requestID, string $newStatus, ?int $userID, ?string $remark = null, array $extra = []): bool
    {
        $old = Database::value('SELECT status FROM request WHERE request_id = ?', [$requestID]);
        $set = ['status = ?']; $p = [$newStatus];
        foreach ($extra as $k => $v) { $set[] = "`$k` = ?"; $p[] = $v; }
        $p[] = $requestID;
        Database::execute('UPDATE request SET ' . implode(', ', $set) . ' WHERE request_id = ?', $p);
        RequestStatusHistory::record($requestID, $old, $newStatus, $userID, $remark);
        return true;
    }

    /** Saves other columns (distance and charge, reminder flag). */
    public static function update(int $requestID, array $fields): bool
    {
        $allowed = ['distance_km', 'charge', 'reminder_sent', 'document_path'];
        $set = []; $p = [];
        foreach ($fields as $k => $v) { if (in_array($k, $allowed, true)) { $set[] = "`$k` = ?"; $p[] = $v; } }
        if (!$set) { return false; }
        $p[] = $requestID;
        Database::execute('UPDATE request SET ' . implode(', ', $set) . ' WHERE request_id = ?', $p);
        return true;
    }

    /** Pending requests (not Personal) submitted more than $hours hours ago. */
    public static function findPendingOlderThan(int $hours): array
    {
        return Database::query(self::SELECT . " WHERE r.status = 'Pending' AND r.purpose_type <> 'Personal' AND r.date_submitted <= DATE_SUB(NOW(), INTERVAL ? HOUR)", [$hours]);
    }

    /** Requests (Personal included) not fully approved yet (Pending, Approved by HoD, Driver Assigned) submitted more than $hours hours ago. */
    public static function findUnapprovedOlderThan(int $hours): array
    {
        return Database::query(self::SELECT . " WHERE r.status IN ('Pending', 'Approved by HoD', 'Driver Assigned') AND r.date_submitted <= DATE_SUB(NOW(), INTERVAL ? HOUR)", [$hours]);
    }

    /** Requests (Personal included) that are still not approved when their departure time comes (includes Urgent requests). */
    public static function findUnapprovedDeparted(): array
    {
        return Database::query(self::SELECT . " WHERE r.status IN ('Pending', 'Approved by HoD', 'Driver Assigned') AND r.depart_datetime <= NOW()");
    }

    /** Approved requests whose return time has passed. */
    public static function findApprovedReturned(): array
    {
        return Database::query(self::SELECT . " WHERE r.status = 'Approved' AND r.return_datetime <= NOW()");
    }

    /** Active non-Pay-and-Claim requests of a vehicle type whose buffered return time has not passed. */
    public static function findUpcomingActiveByType(string $type): array
    {
        $buf = (int)setting('BUFFER_HOURS');
        return Database::query(self::SELECT . " WHERE r.vehicle_type = ? AND r.status IN ('Pending', 'Approved by HoD', 'Driver Assigned', 'Approved')
                                 AND r.driver_option <> 'Pay and Claim' AND DATE_ADD(r.return_datetime, INTERVAL ? HOUR) > NOW()
                                 ORDER BY r.depart_datetime", [$type, $buf]);
    }

    /** distanceKm x the charge per km (RM3). */
    public static function calculateCharge(float $distanceKm, float $chargePerKm = 3.0): float
    {
        return round($distanceKm * $chargePerKm, 2);
    }
}
