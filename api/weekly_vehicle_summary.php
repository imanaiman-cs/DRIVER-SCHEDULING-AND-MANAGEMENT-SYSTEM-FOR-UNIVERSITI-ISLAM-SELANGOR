<?php
// ============================================================
// api/weekly_vehicle_summary.php  -  Public aggregate weekly vehicle availability for login.php
//   GET ?week=YYYY-MM-DD  ->  {"ok":true,"week_monday":"...","week_label":"...","total_vehicles":N,"scheduled_vehicles":N,"available_vehicles":N,"by_type":[...]}
// Safety: returns ONLY aggregate counts (never plate numbers, staff details, driver names, or trip info).
// Definitions (consistent with Vehicle::findFree / Task):
//   - total_vehicles:     Active fleet vehicles (vehicle.status = 'Active')
//   - scheduled_vehicles: Active vehicles with an overlapping active reservation or non-cancelled/non-rejected task in [Monday 00:00, +7 days)
//   - available_vehicles: total_vehicles - scheduled_vehicles
// ============================================================
require_once '../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$rawDate = (string)($_GET['week'] ?? '');
$baseDate = isValidDate($rawDate) ? $rawDate : date('Y-m-d');
$monday = weekMonday($baseDate);
$sunday = date('Y-m-d', strtotime("$monday +6 days"));
$weekStart = "$monday 00:00:00";
$weekEnd   = date('Y-m-d', strtotime("$monday +7 days")) . ' 00:00:00';

try {
    $rows = Database::query(
        "SELECT v.type,
                COUNT(*) AS total,
                SUM(CASE WHEN (
                    EXISTS (
                        SELECT 1 FROM vehicle_reservation r
                        WHERE r.vehicle_id = v.vehicle_id AND r.status = 'Active'
                          AND r.start_datetime < ? AND r.end_datetime > ?
                    )
                    OR EXISTS (
                        SELECT 1 FROM task t
                        WHERE t.vehicle_id = v.vehicle_id AND t.status NOT IN ('Cancelled', 'Rejected')
                          AND t.start_datetime < ? AND COALESCE(t.end_datetime, DATE_ADD(t.start_datetime, INTERVAL 1 HOUR)) > ?
                    )
                ) THEN 1 ELSE 0 END) AS scheduled
         FROM vehicle v
         WHERE v.status = 'Active'
         GROUP BY v.type
         ORDER BY FIELD(v.type, 'Car', 'MPV', 'Van', 'Bus', 'Lorry')",
        [$weekEnd, $weekStart, $weekEnd, $weekStart]
    );

    $total = 0;
    $scheduled = 0;
    $byType = [];
    foreach ($rows as $r) {
        $t = (int)$r['total'];
        $s = (int)$r['scheduled'];
        $a = max(0, $t - $s);
        $total += $t;
        $scheduled += $s;
        $byType[] = [
            'type'      => (string)$r['type'],
            'total'     => $t,
            'scheduled' => $s,
            'available' => $a,
        ];
    }

    $sameMonth = date('M Y', strtotime($monday)) === date('M Y', strtotime($sunday));
    $weekLabel = ($sameMonth ? date('d', strtotime($monday)) : date('d M', strtotime($monday)))
               . ' – ' . date('d M Y', strtotime($sunday));

    echo json_encode([
        'ok'                 => true,
        'week_monday'        => $monday,
        'prev_week'          => date('Y-m-d', strtotime("$monday -7 days")),
        'next_week'          => date('Y-m-d', strtotime("$monday +7 days")),
        'week_label'         => $weekLabel,
        'total_vehicles'     => $total,
        'scheduled_vehicles' => $scheduled,
        'available_vehicles' => max(0, $total - $scheduled),
        'by_type'            => $byType,
        'updated_at'         => date('H:i:s'),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Unable to load fleet summary.'], JSON_UNESCAPED_UNICODE);
}
