<?php
// ============================================================
// FactBuilder (Domain Layer)
// Builds the facts of one driver for one task. The rule engine compares only these facts, never raw SQL.
//   driver.status          Active / Inactive            (driver and user)
//   driver.driver_category Carpool / Management
//   has_required_licence        bool: holds the licence class the vehicle needs (vehicle.licence_required) AND the licence has not expired by the trip end date (Driver::hasLicence)
//   has_approved_unavailability bool: approved schedule_change overlapping the trip date(s)
//   has_overlap                 bool: another task where start1 < end2 AND start2 < end1
//   on_welfare_duty             bool: any part of the trip overlaps a welfare duty of the driver (warning rule)
//   just_finished_welfare_duty  bool: the trip starts on the calendar day after a welfare duty of the driver (warning rule)
// $ctx: licence, start, end, except_task (int[]), except_request (int)
// ============================================================

class FactBuilder
{
    public const FACTS = ['driver.status', 'driver.driver_category', 'has_required_licence', 'has_approved_unavailability', 'has_overlap', 'on_welfare_duty', 'just_finished_welfare_duty'];

    /** The value of one fact. Throws for a fact that is not in FACTS. */
    public function fact(string $fact, array $driver, array $ctx): string|bool
    {
        $id = (int)$driver['driver_id'];
        return match ($fact) {
            'driver.status' => (string)$driver['status'],
            'driver.driver_category' => (string)($driver['driver_category'] ?? Driver::CARPOOL),
            'has_required_licence' => Driver::hasLicence($driver, $ctx['licence'], substr($ctx['end'], 0, 10)),
            'has_approved_unavailability' => ScheduleChange::isApprovedOn($id, substr($ctx['start'], 0, 10), date('Y-m-d', strtotime($ctx['end']) - 1)),
            'has_overlap' => (bool)Task::findOverlapping($id, $ctx['start'], $ctx['end'], (array)($ctx['except_task'] ?? []), (int)($ctx['except_request'] ?? 0)),
            'on_welfare_duty' => Driver::isOnWelfareDuty($id, $ctx['start'], $ctx['end']),
            'just_finished_welfare_duty' => Driver::welfareEndedBefore($id, $ctx['start']) !== null,
            default => throw new InvalidArgumentException("Unknown fact '$fact'"),
        };
    }

    /** The facts named in $needed (all of them when empty), keyed by fact name. Only those are computed. */
    public function build(array $driver, array $ctx, array $needed = []): array
    {
        $facts = [];
        foreach ($needed ?: self::FACTS as $f) { $facts[$f] = $this->fact($f, $driver, $ctx); }
        return $facts;
    }
}
