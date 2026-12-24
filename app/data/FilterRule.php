<?php
// ============================================================
// FilterRule (Data Access Layer)
// Reads the Stage 1 rules of UC009 from table `filter_rule`. Rule = fact + operator + value; when the condition is TRUE
// the driver is REMOVED. The RuleEngine (Domain Layer) evaluates them.
// ============================================================

class FilterRule
{
    /** Upgrades a legacy R04_LEAVE / on_approved_leave row in an already-imported database to R04_UNAVAILABLE / has_approved_unavailability. */
    private static function syncLegacyRules(): void
    {
        static $synced = false;
        if ($synced) { return; }
        $synced = true;
        try {
            Database::execute(
                "UPDATE filter_rule
                    SET rule_code = 'R04_UNAVAILABLE',
                        rule_name = 'Driver Unavailability',
                        fact = 'has_approved_unavailability',
                        description = 'Remove the driver with an approved schedule change (unavailability) on the trip date'
                  WHERE rule_code = 'R04_LEAVE' OR fact = 'on_approved_leave'"
            );
        } catch (Throwable $e) {
            appLog('error', 'FilterRule::syncLegacyRules: ' . $e->getMessage());
        }
    }

    /**
     * The active rules of one type, in the order they are executed (sequence_no): 'filter' removes the driver, 'warning' only warns.
     * A database that has not run the 2026-12-24 migration has no type column: every rule is then a filter and there is no warning.
     */
    public static function findActive(string $type = 'filter'): array
    {
        self::syncLegacyRules();
        try {
            return Database::query('SELECT * FROM filter_rule WHERE is_active = 1 AND type = ? ORDER BY sequence_no, rule_id', [$type]);
        } catch (Throwable $e) {
            if ($type !== 'filter') { return []; }
            return Database::query('SELECT * FROM filter_rule WHERE is_active = 1 ORDER BY sequence_no, rule_id');
        }
    }

    public static function findAll(): array
    {
        self::syncLegacyRules();
        return Database::query('SELECT * FROM filter_rule ORDER BY sequence_no, rule_id');
    }
}
