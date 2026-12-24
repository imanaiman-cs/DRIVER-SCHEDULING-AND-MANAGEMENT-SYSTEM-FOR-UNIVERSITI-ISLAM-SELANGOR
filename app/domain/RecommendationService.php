<?php
// ============================================================
// SDD_CLASS_206 - RecommendationService (Domain Layer, SDD_PKG_200)
// UC009 Recommend Driver, two stages.
//   Stage 1 rule-based filtering by the RuleEngine: the rules (fact, operator, value) are stored in MySQL (table filter_rule); a driver for whom a rule is TRUE is removed:
//     active account, licence class the vehicle needs, not a Management driver,
//     no approved unavailability (schedule change), no task overlapping the trip (start1 < end2 AND start2 < end1)
//   Stage 2 weighted scoring (SAW 50/30/20), highest score first:
//     score = 0.5 x (1 - tasks / maxTasks) + 0.3 x (1 - weekend tasks / maxWeekend) + 0.2 x (years / maxYears)
//   The result also flags drivers on welfare duty and drivers who recently returned (they stay in the list).
//   Management drivers are never recommended; the Administrative Assistant picks one with Select Management Driver
//   ($o['management'] = true lists only them, with the same rules) for a top management request.
// The best RECOMMEND_TOP drivers are Recommended; choosing another driver needs a confirmation (UC003 A2).
// ============================================================

class RecommendationService
{
    private float $weightTasks;
    private float $weightWeekend;
    private float $weightExperience;
    private RuleEngine $engine;

    public function __construct()
    {
        $this->engine = new RuleEngine();
        $this->weightTasks = (float)setting('W_TASKS');
        $this->weightWeekend = (float)setting('W_WEEKEND');
        $this->weightExperience = (float)setting('W_EXPERIENCE');
    }

    /**
     * Returns available drivers ranked by score (SDD 5.17.2.1).
     * $licence: the licence class the vehicle needs. $o: except_task (int[]), except_request, exclude_driver, management (bool: list the Management drivers instead).
     * @return array{ranked: array, excluded: array}
     */
    public function recommendDrivers(string $licence, string $start, string $end, array $o = []): array
    {
        $month = substr($start, 0, 7);
        $counts = Driver::monthCounts($month);
        $cands = []; $excluded = [];
        $mgmtMode = !empty($o['management']);
        // Stage 1: the rule engine applies the rules stored in MySQL; Select Management Driver does not apply the category rule
        $ctx = $this->context($licence, $start, $end, $o);
        $skip = $mgmtMode ? ['driver.driver_category'] : [];
        $this->engine->beginBatch();
        foreach (Driver::findActive() as $d) {
            $id = (int)$d['driver_id'];
            if ($id === (int)($o['exclude_driver'] ?? 0)) { continue; }
            if ($mgmtMode && !Driver::isManagement($d)) { continue; }
            if ($rule = $this->engine->firstRemovingRule($d, $ctx, $skip)) {
                $excluded[] = ['driver_id' => $id, 'name' => $d['name'], 'reason' => $this->reason($rule, $d, $ctx)];
                continue;
            }
            $c = $counts[$id] ?? ['request' => 0, 'internal' => 0, 'welfare' => 0, 'weekend' => 0, 'tasks' => 0, 'hours' => 0];
            $cands[] = ['driver_id' => $id, 'name' => $d['name'], 'phone' => $d['phone_no'], 'years' => Driver::getYearsOfExperience($d, substr($start, 0, 10)),
                        'on_welfare' => Driver::isOnWelfareDuty($id, $start, $end),
                        'warnings' => $this->warningMessages($this->engine->warnings($d, $ctx), $d, $ctx),
                        'recently_returned' => Driver::recentlyReturned($id, $start, (int)setting('RECENTLY_RETURNED_HOURS')), 'management' => $mgmtMode] + $c;
        }
        $this->engine->endBatch();
        $max = ['tasks' => max(1, ...array_merge([0], array_column($cands, 'tasks'))), 'weekend' => max(1, ...array_merge([0], array_column($cands, 'weekend'))),
                'years' => max(1, ...array_merge([0], array_column($cands, 'years')))];
        foreach ($cands as &$c) { $c['score'] = $this->calculateScore($c, $max); }
        unset($c);
        usort($cands, fn($a, $b) => [$b['score'], $a['tasks'], $a['name']] <=> [$a['score'], $b['tasks'], $b['name']]);
        $top = (int)setting('RECOMMEND_TOP');
        foreach ($cands as $i => &$c) { $c['rank'] = $i + 1; $c['recommended'] = $i < $top; }
        unset($c);
        return ['ranked' => $cands, 'excluded' => $excluded];
    }

    /**
     * The weighted score of one driver, between 0 and 1 (SDD 5.17.2.2).
     * $c: tasks, weekend, years of the driver. $max: the highest of each among the drivers (at least 1).
     */
    public function calculateScore(array $c, array $max): float
    {
        $taskPart = 1 - $c['tasks'] / max(1, $max['tasks']);
        $weekendPart = 1 - $c['weekend'] / max(1, $max['weekend']);
        $experiencePart = $c['years'] / max(1, $max['years']);
        return round($this->weightTasks * $taskPart + $this->weightWeekend * $weekendPart + $this->weightExperience * $experiencePart, 4);
    }

    /**
     * Why a driver cannot take a task, or null. Every assignment checks it, so a driver who fails the filters can never
     * be saved, even when chosen outside the recommendation. Stage 1 of UC009, one rule after another.
     * $allowManagement is true when the Administrative Assistant chooses Select Management Driver.
     */
    public function unavailableReason(array $driver, string $licence, string $start, string $end, array $exceptTaskIDs = [], int $exceptRequestID = 0, bool $allowManagement = false): ?string
    {
        $ctx = $this->context($licence, $start, $end, ['except_task' => $exceptTaskIDs, 'except_request' => $exceptRequestID]);
        $rule = $this->engine->firstRemovingRule($driver, $ctx, $allowManagement ? ['driver.driver_category'] : []);
        return $rule ? $this->reason($rule, $driver, $ctx) : null;
    }

    private function context(string $licence, string $start, string $end, array $o): array
    {
        return ['licence' => $licence, 'start' => $start, 'end' => $end,
                'except_task' => array_map('intval', (array)($o['except_task'] ?? [])), 'except_request' => (int)($o['except_request'] ?? 0)];
    }

    /**
     * The warnings of a driver as ['code' => rule_code, 'text' => words]. Only warnings: the driver stays in the list and the score does not change.
     * @return array<int, array{code: string, text: string}>
     */
    private function warningMessages(array $rules, array $driver, array $ctx): array
    {
        $out = [];
        foreach ($rules as $r) {
            $text = match ($r['fact']) {
                'on_welfare_duty' => 'On welfare duty on ' . $this->welfareDates((int)$driver['driver_id'], $ctx['start'], $ctx['end']),
                'just_finished_welfare_duty' => 'Just finished welfare duty at 12:00 am, ' . rtrim(rtrim(number_format((float)Driver::welfareEndedBefore((int)$driver['driver_id'], $ctx['start']), 1, '.', ''), '0'), '.') . ' hours before this task',
                default => (string)($r['description'] ?: $r['rule_name']),
            };
            $out[] = ['code' => $r['rule_code'], 'text' => $text];
        }
        return $out;
    }

    /** The date(s) of the welfare duty that overlap the trip, e.g. "25 Dec 2026" or "25 Dec 2026, 26 Dec 2026". */
    private function welfareDates(int $driverID, string $start, string $end): string
    {
        $rows = Database::query("SELECT start_datetime FROM task WHERE driver_id = ? AND task_source = 'Welfare Duty' AND status IN ('Driver Assigned', 'Approved', 'Completed')
                                  AND start_datetime < ? AND end_datetime > ? ORDER BY start_datetime", [$driverID, $end, $start]);
        return implode(', ', array_map(fn($r) => date('d M Y', strtotime($r['start_datetime'])), $rows)) ?: date('d M Y', strtotime($start));
    }

    /** The words shown to the Administrative Assistant for the rule that removed a driver. */
    private function reason(array $rule, array $driver, array $ctx): string
    {
        return match ($rule['fact']) {
            'driver.status' => 'the account is not active',
            'has_required_licence' => 'no ' . $ctx['licence'] . ' licence',
            'driver.driver_category' => 'a Management driver (use Select Management Driver)',
            'has_approved_unavailability' => 'approved schedule change on that date',
            'has_overlap' => $this->overlapReason((int)$driver['driver_id'], $ctx['start'], $ctx['end'], $ctx['except_task'], $ctx['except_request']),
            default => (string)($rule['description'] ?: $rule['rule_name']),
        };
    }

    private function overlapReason(int $driverID, string $start, string $end, array $exceptTaskIDs, int $exceptRequestID): string
    {
        if ($c = Task::findOverlapping($driverID, $start, $end, $exceptTaskIDs, $exceptRequestID)) {
            $t = $c[0];
            return 'already has ' . ($t['task_source'] === Task::REQUEST ? 'a request task' . ($t['request_id'] ? ' (#' . $t['request_id'] . ')' : '') : 'an internal task') . ' at ' . fmtPeriod($t['start_datetime'], $t['end_datetime']);
        }
        return 'already has a task at that time';
    }

    /** The reason for one driver by ID. */
    public function driverUnavailableReason(int $driverID, string $licence, string $start, string $end, array $exceptTaskIDs = [], int $exceptRequestID = 0, bool $allowManagement = false): ?string
    {
        if (Database::inTransaction()) { Driver::lock($driverID); }   // check and save happen under the lock: no double booking
        $d = Driver::findByID($driverID);
        return $d ? $this->unavailableReason($d, $licence, $start, $end, $exceptTaskIDs, $exceptRequestID, $allowManagement) : 'unknown driver';
    }
}
