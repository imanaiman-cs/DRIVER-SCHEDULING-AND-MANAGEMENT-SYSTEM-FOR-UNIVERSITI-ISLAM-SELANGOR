<?php
// ============================================================
// RuleEngine (Domain Layer)
// Rule-based engine of UC009 stage 1. The rules are data in MySQL (table recommendation_rule: IF condition, THEN Remove).
// The engine reads the Active rules in sort_order, turns each rule_code into its SQL condition and lets MySQL
// return the drivers that no rule removes. Switching a rule to Inactive in the table changes the result, no code change.
// rule_code is looked up in a fixed list below, so nothing from the table is ever put into SQL.
// ============================================================

class RuleEngine
{
    /**
     * The SQL "driver passes" condition of each rule, with its values.
     * $x: licence, start, end, management (bool), except_task (int[]), except_request.
     * @return array{0:string,1:array}|null
     */
    private function condition(string $code, array $x): ?array
    {
        $ex = $x['except_task'] ?: [0];
        return match ($code) {
            'ACTIVE' => ["u.status = 'Active'", []],
            'LICENCE' => ['EXISTS (SELECT 1 FROM driver_licence l WHERE l.driver_id = dr.driver_id AND l.licence_class = ?)', [$x['licence']]],
            'LICENCE_VALID' => ['dr.licence_expiry >= ?', [substr($x['end'], 0, 10)]],
            'MANAGEMENT' => ['dr.driver_category = ?', [$x['management'] ? Driver::MANAGEMENT : Driver::CARPOOL]],
            'NO_LEAVE' => ["NOT EXISTS (SELECT 1 FROM schedule_change sc WHERE sc.driver_id = dr.driver_id AND sc.status = 'Approved' AND sc.start_date <= ? AND sc.end_date >= ?)",
                           [date('Y-m-d', strtotime($x['end']) - 1), substr($x['start'], 0, 10)]],
            'NO_OVERLAP' => ["NOT EXISTS (SELECT 1 FROM task t WHERE t.driver_id = dr.driver_id AND t.task_source IN ('Request', 'Internal') AND t.status IN ('Driver Assigned', 'Approved', 'Completed')
                                AND t.task_id NOT IN (" . Database::placeholders($ex) . ") AND NOT (t.request_id IS NOT NULL AND t.request_id = ?) AND t.start_datetime < ? AND t.end_datetime > ?)",
                             array_merge($ex, [$x['except_request'], $x['end'], $x['start']])],
            default => null,   // an unknown rule_code is ignored
        };
    }

    private function context(string $licence, string $start, string $end, array $o): array
    {
        return ['licence' => $licence, 'start' => $start, 'end' => $end, 'management' => !empty($o['management']),
                'except_task' => array_map('intval', (array)($o['except_task'] ?? [])), 'except_request' => (int)($o['except_request'] ?? 0)];
    }

    /** The drivers that pass every Active rule (one query). */
    public function eligibleDrivers(string $licence, string $start, string $end, array $o = []): array
    {
        $x = $this->context($licence, $start, $end, $o);
        $where = []; $params = [];
        foreach (RecommendationRule::findActive() as $r) {
            if ($c = $this->condition($r['rule_code'], $x)) { $where[] = $c[0]; $params = array_merge($params, $c[1]); }
        }
        return Driver::findWhere($where, $params);
    }

    /** The first Active rule (in order) that removes the driver, or null when the driver passes all of them. */
    public function firstFailedRule(int $driverID, string $licence, string $start, string $end, array $o = []): ?array
    {
        $x = $this->context($licence, $start, $end, $o);
        foreach (RecommendationRule::findActive() as $r) {
            if (!($c = $this->condition($r['rule_code'], $x))) { continue; }
            if (!Driver::findWhere([$c[0], 'dr.driver_id = ?'], array_merge($c[1], [$driverID]))) { return $r; }
        }
        return null;
    }
}
